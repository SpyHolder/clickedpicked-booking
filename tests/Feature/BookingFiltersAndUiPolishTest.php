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
use Tests\TestCase;

class BookingFiltersAndUiPolishTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;
    private Room $studio;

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

        $this->studio = Room::create([
            'nama_room' => 'Room 2',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 8,
            'harga_per_orang' => 30000,
            'durasi_menit' => 8,
            'jeda_booking_menit' => 30,
            'status' => RoomStatus::AKTIF->value,
        ]);
    }

    public function test_admin_booking_list_filters_by_search_and_date_range(): void
    {
        $booking1 = Booking::create([
            'kode_booking' => 'BK-ALPHA001',
            'nama_pelanggan' => 'Clara Wijaya',
            'no_hp_pelanggan' => '6281211112222',
            'tanggal_booking' => now()->toDateString(),
            'status_booking' => BookingStatus::CONFIRMED->value,
            'total_harga' => 120000,
        ]);
        BookingDetail::create([
            'id_booking' => $booking1->id_booking,
            'id_room' => $this->studio->id_room,
            'tanggal_sesi' => now()->addDays(2)->toDateString(),
            'jam_mulai' => '10:00',
            'jam_selesai' => '10:08',
            'jam_blok_selesai' => '10:30',
            'jumlah_orang' => 2,
            'harga_satuan' => 30000,
            'harga' => 60000,
        ]);

        $booking2 = Booking::create([
            'kode_booking' => 'BK-BETA0002',
            'nama_pelanggan' => 'Doni Pratama',
            'no_hp_pelanggan' => '6281399990000',
            'tanggal_booking' => now()->toDateString(),
            'status_booking' => BookingStatus::CONFIRMED->value,
            'total_harga' => 90000,
        ]);
        BookingDetail::create([
            'id_booking' => $booking2->id_booking,
            'id_room' => $this->studio->id_room,
            'tanggal_sesi' => now()->addDays(10)->toDateString(),
            'jam_mulai' => '14:00',
            'jam_selesai' => '14:08',
            'jam_blok_selesai' => '14:30',
            'jumlah_orang' => 3,
            'harga_satuan' => 30000,
            'harga' => 90000,
        ]);

        // Filter berdasarkan pencarian nama/kode
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.booking.index', ['q' => 'Clara']))
            ->assertOk()
            ->assertSee('BK-ALPHA001')
            ->assertDontSee('BK-BETA0002');

        // Filter berdasarkan rentang tanggal sesi
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.booking.index', [
                'tanggal_dari' => now()->addDays(8)->toDateString(),
                'tanggal_sampai' => now()->addDays(12)->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('BK-BETA0002')
            ->assertDontSee('BK-ALPHA001');
    }

    public function test_custom_error_pages_render_with_studio_theme(): void
    {
        $this->get('/halaman-tidak-ditemukan-xyz')
            ->assertStatus(404)
            ->assertSee('Halaman atau kode tidak ditemukan')
            ->assertSee('Clicked Picked Studios');

        $this->assertStringContainsString('Sesi halaman telah habis', view('errors.419')->render());
        $this->assertStringContainsString('Terlalu banyak percobaan', view('errors.429')->render());
        $this->assertStringContainsString('Studio sedang dalam pemeliharaan', view('errors.503')->render());
    }

    public function test_public_edit_foto_form_contains_wa_confirmation_modal_and_anti_paste(): void
    {
        $this->get(route('edit-foto.form', $this->studio->id_room))
            ->assertOk()
            ->assertSee('submit-confirm-modal')
            ->assertSee('tempel / paste dinonaktifkan');
    }

    public function test_admin_booking_detail_only_offers_valid_status_transitions(): void
    {
        $pendingBooking = Booking::create([
            'kode_booking' => 'BK-PENDUX01',
            'nama_pelanggan' => 'Tamu Pending',
            'no_hp_pelanggan' => '6281211110000',
            'tanggal_booking' => now()->toDateString(),
            'status_booking' => BookingStatus::PENDING->value,
            'total_harga' => 60000,
        ]);

        $confirmedBooking = Booking::create([
            'kode_booking' => 'BK-CONFUX01',
            'nama_pelanggan' => 'Tamu Confirmed',
            'no_hp_pelanggan' => '6281211110001',
            'tanggal_booking' => now()->toDateString(),
            'status_booking' => BookingStatus::CONFIRMED->value,
            'total_harga' => 60000,
        ]);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.booking.show', $pendingBooking->id_booking))
            ->assertOk()
            ->assertSee('Batalkan Booking')
            ->assertDontSee('<option value="confirmed"', false)
            ->assertDontSee('<option value="done"', false);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.booking.show', $confirmedBooking->id_booking))
            ->assertOk()
            ->assertSee('<option value="done"', false)
            ->assertSee('<option value="cancelled"', false)
            ->assertDontSee('<option value="confirmed"', false);
    }
}
