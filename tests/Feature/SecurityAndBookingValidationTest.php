<?php

namespace Tests\Feature;

use App\Enums\RoomStatus;
use App\Models\Room;
use App\Models\RoomPackage;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityAndBookingValidationTest extends TestCase
{
    use RefreshDatabase;

    private Room $studio;
    private RoomPackage $package;

    protected function setUp(): void
    {
        parent::setUp();

        $this->studio = Room::create([
            'nama_room' => 'Room 2',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 4,
            'status' => RoomStatus::AKTIF->value,
        ]);

        $this->package = RoomPackage::create([
            'id_room' => $this->studio->id_room,
            'harga' => 120000,
            'tipe_harga' => 'per_sesi',
            'durasi_menit' => 30,
            'deskripsi_benefit' => 'Sesi 30 menit',
            'is_active' => true,
        ]);
    }

    public function test_step1_rejects_mismatched_package_or_inactive_room(): void
    {
        $otherRoom = Room::create([
            'nama_room' => 'Room 3',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 8,
            'status' => RoomStatus::AKTIF->value,
        ]);

        $otherPackage = RoomPackage::create([
            'id_room' => $otherRoom->id_room,
            'harga' => 150000,
            'tipe_harga' => 'per_sesi',
            'durasi_menit' => 30,
            'is_active' => true,
        ]);

        // Paket milik Room 3 dipakai untuk Room 2 -> harus ditolak
        $this->post(route('booking.step1'), [
            'nama_pelanggan' => 'Andi',
            'no_hp_pelanggan' => '081234567890',
            'id_room' => $this->studio->id_room,
            'id_package' => $otherPackage->id_package,
        ])->assertSessionHasErrors('id_package');
    }

    public function test_step2_rejects_date_beyond_90_days_and_excess_capacity(): void
    {
        $this->withSession([
            'booking_draft' => [
                'nama_pelanggan' => 'Sari',
                'no_hp_pelanggan' => '6281234567890',
                'email_pelanggan' => null,
                'id_room' => $this->studio->id_room,
                'id_package' => $this->package->id_package,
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
                'id_package' => $this->package->id_package,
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
                    'id_package' => $this->package->id_package,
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
