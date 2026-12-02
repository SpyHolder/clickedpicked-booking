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
}
