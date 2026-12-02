<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ConsoleCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_expire_pending_bookings_cancels_only_unpaid_expired_bookings(): void
    {
        // 1. Booking pending tanpa bukti bayar > 6 jam -> harus dibatalkan
        $expiredUnpaid = Booking::create([
            'kode_booking' => 'BK-EXP00001',
            'nama_pelanggan' => 'Expired User',
            'no_hp_pelanggan' => '6281111111111',
            'tanggal_booking' => now()->toDateString(),
            'status_booking' => BookingStatus::PENDING->value,
            'total_harga' => 120000,
        ]);
        Booking::where('id_booking', $expiredUnpaid->id_booking)->update([
            'created_at' => now()->subHours(7),
        ]);

        // 2. Booking pending yang sudah upload bukti bayar (menunggu verifikasi admin) > 6 jam -> TIDAK dibatalkan
        $waitingVerification = Booking::create([
            'kode_booking' => 'BK-WAIT0002',
            'nama_pelanggan' => 'Waiting Admin',
            'no_hp_pelanggan' => '6282222222222',
            'tanggal_booking' => now()->toDateString(),
            'status_booking' => BookingStatus::PENDING->value,
            'total_harga' => 120000,
        ]);
        Booking::where('id_booking', $waitingVerification->id_booking)->update([
            'created_at' => now()->subHours(8),
        ]);
        Payment::create([
            'id_booking' => $waitingVerification->id_booking,
            'jenis_pembayaran' => 'booking',
            'metode_pembayaran' => 'qris',
            'jumlah_bayar' => 120000,
            'tanggal_bayar' => now()->toDateString(),
            'status_pembayaran' => PaymentStatus::PENDING->value,
            'bukti_pembayaran' => 'payment-proofs/valid.jpg',
        ]);

        // 3. Booking pending baru (< 6 jam) -> TIDAK dibatalkan
        $freshBooking = Booking::create([
            'kode_booking' => 'BK-NEW00003',
            'nama_pelanggan' => 'Fresh User',
            'no_hp_pelanggan' => '6283333333333',
            'tanggal_booking' => now()->toDateString(),
            'status_booking' => BookingStatus::PENDING->value,
            'total_harga' => 120000,
        ]);

        $this->artisan('bookings:expire-pending')
            ->assertExitCode(0);

        $this->assertSame(BookingStatus::CANCELLED, $expiredUnpaid->fresh()->status_booking);
        $this->assertSame(BookingStatus::PENDING, $waitingVerification->fresh()->status_booking);
        $this->assertSame(BookingStatus::PENDING, $freshBooking->fresh()->status_booking);
    }

    public function test_sweep_temp_files_deletes_old_temp_and_orphan_files_only(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        Storage::disk('private')->put('temp/old-file.jpg', 'old');
        Storage::disk('private')->put('temp/fresh-file.jpg', 'new');
        Storage::disk('private')->put('payment-proofs/orphan.jpg', 'orphan');
        Storage::disk('private')->put('payment-proofs/referenced.jpg', 'valid');
        Storage::disk('public')->put('temp/public-old.png', 'old');

        $booking = Booking::create([
            'kode_booking' => 'BK-REF00001',
            'nama_pelanggan' => 'Ref User',
            'no_hp_pelanggan' => '6284444444444',
            'tanggal_booking' => now()->toDateString(),
            'status_booking' => BookingStatus::PENDING->value,
            'total_harga' => 120000,
        ]);

        Payment::create([
            'id_booking' => $booking->id_booking,
            'jenis_pembayaran' => 'booking',
            'metode_pembayaran' => 'qris',
            'jumlah_bayar' => 120000,
            'tanggal_bayar' => now()->toDateString(),
            'status_pembayaran' => PaymentStatus::PENDING->value,
            'bukti_pembayaran' => 'payment-proofs/referenced.jpg',
        ]);

        // Set mtime > 24 jam lalu pada file lama & yatim
        $oldTimestamp = now()->subHours(30)->getTimestamp();
        touch(Storage::disk('private')->path('temp/old-file.jpg'), $oldTimestamp);
        touch(Storage::disk('private')->path('payment-proofs/orphan.jpg'), $oldTimestamp);
        touch(Storage::disk('private')->path('payment-proofs/referenced.jpg'), $oldTimestamp);
        touch(Storage::disk('public')->path('temp/public-old.png'), $oldTimestamp);

        $this->artisan('files:sweep-temp')
            ->assertExitCode(0);

        Storage::disk('private')->assertMissing('temp/old-file.jpg');
        Storage::disk('private')->assertMissing('payment-proofs/orphan.jpg');
        Storage::disk('public')->assertMissing('temp/public-old.png');

        // File baru dan file yang masih direferensikan database tidak boleh terhapus
        Storage::disk('private')->assertExists('temp/fresh-file.jpg');
        Storage::disk('private')->assertExists('payment-proofs/referenced.jpg');
    }
}
