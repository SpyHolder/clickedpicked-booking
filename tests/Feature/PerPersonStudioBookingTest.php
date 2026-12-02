<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\BookingDetail;
use App\Models\Room;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PerPersonStudioBookingTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;
    private Room $room2;
    private Room $room3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::create([
            'nama' => 'Admin Studio',
            'email' => 'admin@clicked.studio',
            'password' => Hash::make('password123'),
            'no_hp' => '6281111111111',
            'is_active' => true,
        ]);

        $this->room2 = Room::create([
            'nama_room' => 'Room 2',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 8,
            'harga_per_orang' => 30000,
            'durasi_menit' => 8,
            'jeda_booking_menit' => 30,
            'status' => RoomStatus::AKTIF->value,
        ]);

        $this->room3 = Room::create([
            'nama_room' => 'Room 3',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 10,
            'harga_per_orang' => 45000,
            'durasi_menit' => 8,
            'jeda_booking_menit' => 30,
            'status' => RoomStatus::AKTIF->value,
        ]);
    }

    public function test_public_catalog_and_wizard_display_per_person_pricing_without_packages(): void
    {
        $this->get(route('studio.index'))
            ->assertOk()
            ->assertSee('30.000 / orang')
            ->assertSee('45.000 / orang')
            ->assertDontSee('Lihat Detail &amp; Paket', false);

        $this->get(route('studio.show', $this->room2->id_room))
            ->assertOk()
            ->assertSee('Tarif per Orang')
            ->assertSee('30.000')
            ->assertSee('8 menit')
            ->assertSee('30 menit');

        $this->get(route('booking.wizard'))
            ->assertOk()
            ->assertSee('Rp 30.000/orang')
            ->assertDontSee('id="id_package"', false);
    }

    public function test_single_person_booking_calculates_unit_price_and_blocks_full_30_minutes(): void
    {
        $targetDate = now()->addDays(2)->toDateString();

        // Langkah 1 tanpa id_package
        $this->post(route('booking.step1'), [
            'nama_pelanggan' => 'Dina Putri',
            'no_hp_pelanggan' => '081234567890',
            'email_pelanggan' => 'dina@example.com',
            'id_room' => $this->room2->id_room,
        ])->assertRedirect(route('booking.step2'));

        // Langkah 2 untuk 1 orang
        $step2Res = $this->post(route('booking.step2.process'), [
            'tanggal_sesi' => $targetDate,
            'jam_mulai' => '10:00',
            'jumlah_orang' => 1,
        ]);

        $booking = Booking::where('nama_pelanggan', 'Dina Putri')->firstOrFail();
        $step2Res->assertRedirect(route('booking.payment', $booking->kode_booking));

        $this->assertEquals(30000, (int) $booking->total_harga);

        $detail = BookingDetail::where('id_booking', $booking->id_booking)->firstOrFail();
        $this->assertFalse(Schema::hasTable('room_packages'));
        $this->assertFalse(Schema::hasTable('delivery_items'));
        $this->assertFalse(Schema::hasTable('users'));
        $this->assertFalse(Schema::hasTable('password_reset_tokens'));
        $this->assertFalse(Schema::hasColumn('booking_details', 'id_package'));
        $this->assertFalse(Schema::hasColumn('payments', 'id_request'));
        $this->assertEquals(1, $detail->jumlah_orang);
        $this->assertEquals(30000, (int) $detail->harga_satuan);
        $this->assertEquals(30000, (int) $detail->harga);
        $this->assertSame('10:00', substr((string) $detail->jam_mulai, 0, 5));
        $this->assertSame('10:08', substr((string) $detail->jam_selesai, 0, 5));
        $this->assertSame('10:30', substr((string) $detail->jam_blok_selesai, 0, 5));

        // Pembayaran & status menampilkan rincian per orang
        $this->get(route('booking.payment', $booking->kode_booking))
            ->assertOk()
            ->assertSee('30.000')
            ->assertSee('10:00')
            ->assertSee('10:30');

        $this->get(route('booking.status', $booking->kode_booking))
            ->assertOk()
            ->assertSee('30.000 / orang')
            ->assertSee('8 mnt');

        // Verifikasi slot: 10:00 tidak tersedia, 10:30 tersedia
        $slots = collect($this->getJson(route('booking.slots', [
            'id_room' => $this->room2->id_room,
            'tanggal_sesi' => $targetDate,
        ]))->assertOk()->json('data'));

        $slot1000 = $slots->firstWhere('jam_mulai', '10:00');
        $slot1030 = $slots->firstWhere('jam_mulai', '10:30');
        $this->assertFalse($slot1000['available']);
        $this->assertSame('10:08', $slot1000['jam_selesai']);
        $this->assertSame('10:30', $slot1000['jam_blok_selesai']);
        $this->assertTrue($slot1030['available']);

        // Grup lain mencoba jam 10:15 (di dalam sisa jeda 22 menit setelah foto selesai 10:08) harus ditolak
        $this->withSession([
            'booking_draft' => [
                'nama_pelanggan' => 'Tamu Lain',
                'no_hp_pelanggan' => '6281299990000',
                'email_pelanggan' => null,
                'id_room' => $this->room2->id_room,
            ],
        ])->post(route('booking.step2.process'), [
            'tanggal_sesi' => $targetDate,
            'jam_mulai' => '10:15',
            'jumlah_orang' => 2,
        ])->assertSessionHas('error');

        // Slot berikutnya 10:30 boleh dipesan grup lain dengan jumlah orang berbeda (privat)
        $this->post(route('booking.step2.process'), [
            'tanggal_sesi' => $targetDate,
            'jam_mulai' => '10:30',
            'jumlah_orang' => 3,
        ])->assertRedirect();

        $booking2 = Booking::where('nama_pelanggan', 'Tamu Lain')->firstOrFail();
        $this->assertEquals(90000, (int) $booking2->total_harga);
    }

    public function test_group_booking_uses_customized_room_rate_per_person(): void
    {
        $targetDate = now()->addDays(3)->toDateString();

        $this->post(route('booking.step1'), [
            'nama_pelanggan' => 'Rombongan Kampus',
            'no_hp_pelanggan' => '081355556666',
            'id_room' => $this->room3->id_room,
        ])->assertRedirect(route('booking.step2'));

        $this->post(route('booking.step2.process'), [
            'tanggal_sesi' => $targetDate,
            'jam_mulai' => '14:00',
            'jumlah_orang' => 5,
        ])->assertRedirect();

        $booking = Booking::where('nama_pelanggan', 'Rombongan Kampus')->firstOrFail();
        $this->assertEquals(BookingStatus::PENDING, $booking->status_booking);
        $this->assertEquals(225000, (int) $booking->total_harga); // 5 x 45.000
    }

    public function test_admin_can_create_and_edit_studio_with_custom_per_person_pricing(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.studio.store'), [
                'nama_room' => 'Room 5',
                'cabang' => 'batu_lima',
                'jenis_room' => 'photo_studio',
                'kapasitas' => 12,
                'harga_per_orang' => 35000,
                'durasi_menit' => 10,
                'jeda_booking_menit' => 30,
                'deskripsi' => 'Studio grup besar',
            ])
            ->assertRedirect(route('admin.studio.index', ['tab' => 'batu_lima']));

        $this->assertDatabaseHas('rooms', [
            'nama_room' => 'Room 5',
            'harga_per_orang' => 35000,
            'durasi_menit' => 10,
            'jeda_booking_menit' => 30,
        ]);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.studio.index'))
            ->assertOk()
            ->assertSee('35.000')
            ->assertDontSee('Paket Aktif');
    }
}
