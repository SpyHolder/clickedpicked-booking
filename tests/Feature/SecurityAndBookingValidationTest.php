<?php

namespace Tests\Feature;

use App\Enums\RoomStatus;
use App\Models\Room;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityAndBookingValidationTest extends TestCase
{
    use RefreshDatabase;

    private Room $studio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->studio = Room::create([
            'nama_room' => 'Room 2',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 4,
            'harga_per_orang' => 30000,
            'durasi_menit' => 8,
            'jeda_booking_menit' => 30,
            'status' => RoomStatus::AKTIF->value,
        ]);
    }

    public function test_step1_rejects_photobooth_or_inactive_room(): void
    {
        $inactiveStudio = Room::create([
            'nama_room' => 'Room 9',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 8,
            'harga_per_orang' => 30000,
            'durasi_menit' => 8,
            'jeda_booking_menit' => 30,
            'status' => RoomStatus::NONAKTIF->value,
        ]);

        $photoBooth = Room::create([
            'nama_room' => 'Room 1',
            'cabang' => 'jalan_merdeka',
            'jenis_room' => 'photo_booth',
            'kapasitas' => 4,
            'harga_per_orang' => 0,
            'status' => RoomStatus::AKTIF->value,
        ]);

        $this->post(route('booking.step1'), [
            'nama_pelanggan' => 'Andi',
            'no_hp_pelanggan' => '081234567890',
            'id_room' => $inactiveStudio->id_room,
        ])->assertSessionHasErrors('id_room');

        $this->post(route('booking.step1'), [
            'nama_pelanggan' => 'Andi',
            'no_hp_pelanggan' => '081234567890',
            'id_room' => $photoBooth->id_room,
        ])->assertSessionHasErrors('id_room');
    }

    public function test_step2_rejects_date_beyond_90_days_and_excess_capacity(): void
    {
        $this->withSession([
            'booking_draft' => [
                'nama_pelanggan' => 'Sari',
                'no_hp_pelanggan' => '6281234567890',
                'email_pelanggan' => null,
                'id_room' => $this->studio->id_room,
            ],
        ]);

        $response = $this->post(route('booking.step2.process'), [
            'tanggal_sesi' => now()->addDays(95)->toDateString(),
            'jam_mulai' => '10:00',
            'jumlah_orang' => 10, // melebihi kapasitas studio (4)
        ]);

        $response->assertSessionHasErrors(['tanggal_sesi', 'jumlah_orang']);
    }

    public function test_past_time_slots_today_are_marked_unavailable_and_rejected(): void
    {
        Carbon::setTestNow(Carbon::today()->setTime(13, 15));

        try {
            $slotsResponse = $this->getJson(route('booking.slots', [
                'id_room' => $this->studio->id_room,
                'tanggal_sesi' => now()->toDateString(),
            ]))->assertOk();

            $slots = collect($slotsResponse->json('data'));
            $morningSlot = $slots->firstWhere('jam_mulai', '09:00');
            $afternoonSlot = $slots->firstWhere('jam_mulai', '14:00');

            $this->assertFalse($morningSlot['available']);
            $this->assertTrue($afternoonSlot['available']);

            // Kirim slot 09:00 yang sudah lewat untuk hari ini harus ditolak
            $this->withSession([
                'booking_draft' => [
                    'nama_pelanggan' => 'Budi',
                    'no_hp_pelanggan' => '6281234567890',
                    'email_pelanggan' => null,
                    'id_room' => $this->studio->id_room,
                ],
            ]);

            $this->post(route('booking.step2.process'), [
                'tanggal_sesi' => now()->toDateString(),
                'jam_mulai' => '09:00',
                'jumlah_orang' => 2,
            ])->assertSessionHas('error');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_login_rate_limiter_triggers_429_after_5_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('admin.login.process'), [
                'email' => 'throttle-test@clicked.studio',
                'password' => 'salah-password',
            ])->assertRedirect();
        }

        $this->post(route('admin.login.process'), [
            'email' => 'throttle-test@clicked.studio',
            'password' => 'salah-password',
        ])->assertStatus(429);
    }

    public function test_double_submitting_step2_is_idempotent_and_never_redirects_back_to_step1(): void
    {
        $this->post(route('booking.step1'), [
            'nama_pelanggan' => 'Chris Test',
            'no_hp_pelanggan' => '081378835553',
            'email_pelanggan' => 'chris@gmail.com',
            'id_room' => $this->studio->id_room,
        ])->assertRedirect(route('booking.step2'));

        $token = session('booking_draft.submission_token');
        $this->assertNotEmpty($token);

        $targetDate = now()->addDays(2)->toDateString();

        // Request ke-1: membuat booking & mengarah ke pembayaran
        $res1 = $this->post(route('booking.step2.process'), [
            'draft_token' => $token,
            'tanggal_sesi' => $targetDate,
            'jam_mulai' => '10:00',
            'jumlah_orang' => 3,
        ]);

        $booking = \App\Models\Booking::where('nama_pelanggan', 'Chris Test')->firstOrFail();
        $res1->assertRedirect(route('booking.payment', $booking->kode_booking));

        // Request ke-2 (double-click / ulangi POST dengan token yang sama):
        // Tidak membuat booking ganda dan TIDAK me-redirect balik ke data diri (/booking)
        $res2 = $this->post(route('booking.step2.process'), [
            'draft_token' => $token,
            'tanggal_sesi' => $targetDate,
            'jam_mulai' => '10:00',
            'jumlah_orang' => 3,
        ]);

        $res2->assertRedirect(route('booking.payment', $booking->kode_booking));
        $this->assertSame(1, \App\Models\Booking::where('nama_pelanggan', 'Chris Test')->count());

        // Mengakses /booking/step-2 lagi juga otomatis mengarah ke pembayaran yang sudah terkunci
        $this->get(route('booking.step2'))
            ->assertRedirect(route('booking.payment', $booking->kode_booking));

        // Jika kembali ke /booking, tersedia tautan langsung lanjutkan pembayaran
        $this->get(route('booking.wizard'))
            ->assertOk()
            ->assertSee($booking->kode_booking)
            ->assertSee('Lanjutkan Pembayaran');
    }
}
