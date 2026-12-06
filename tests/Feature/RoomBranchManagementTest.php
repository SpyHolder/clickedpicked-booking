<?php

namespace Tests\Feature;

use App\Enums\RoomStatus;
use App\Models\Admin;
use App\Models\Branch;
use App\Models\Room;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RoomBranchManagementTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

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
    }

    public function test_admin_can_view_studio_split_by_cabang_tabs(): void
    {
        $roomBatu = Room::create([
            'nama_room' => 'Room 2',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 8,
            'status' => RoomStatus::AKTIF->value,
        ]);

        $roomMerdeka = Room::create([
            'nama_room' => 'Room 1',
            'cabang' => 'jalan_merdeka',
            'jenis_room' => 'photo_booth',
            'kapasitas' => 4,
            'status' => RoomStatus::AKTIF->value,
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.studio.index'));

        $response->assertOk()
            ->assertSee('Cabang Batu 5')
            ->assertSee('Cabang Jalan Merdeka')
            ->assertSee('Photo Studio')
            ->assertSee('Photo Booth')
            ->assertSee('Room 2')
            ->assertSee('Room 1');
    }

    public function test_admin_can_create_room_with_cabang_and_jenis_room(): void
    {
        $payload = [
            'nama_room' => 'Room 3',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 10,
            'deskripsi' => 'Photo Studio kapasitas besar',
        ];

        $response = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.studio.store'), $payload);

        $response->assertRedirect(route('admin.studio.index', ['tab' => 'batu_lima']))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('rooms', [
            'nama_room' => 'Room 3',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 10,
        ]);

        $room = Room::where('nama_room', 'Room 3')->first();
        $this->assertEquals('Batu 5', $room->cabang_label);
        $this->assertEquals('Photo Studio', $room->jenis_room_label);
        $this->assertTrue($room->isBookableStudio());
        $this->assertFalse($room->isPhotoBooth());
    }

    public function test_admin_can_create_merdeka_photo_booth_without_manual_typing(): void
    {
        $payload = [
            'nama_room' => 'Room 2',
            'cabang' => 'jalan_merdeka',
            'jenis_room' => 'photo_booth',
            'kapasitas' => 4,
            'deskripsi' => 'Photo booth walk-in Merdeka',
        ];

        $response = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.studio.store'), $payload);

        $response->assertRedirect(route('admin.studio.index', ['tab' => 'jalan_merdeka']))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('rooms', [
            'nama_room' => 'Room 2',
            'cabang' => 'jalan_merdeka',
            'jenis_room' => 'photo_booth',
        ]);

        $room = Room::where('nama_room', 'Room 2')->where('cabang', 'jalan_merdeka')->first();
        $this->assertEquals('Jalan Merdeka', $room->cabang_label);
        $this->assertEquals('Photo Booth', $room->jenis_room_label);
        $this->assertTrue($room->isPhotoBooth());
        $this->assertFalse($room->isBookableStudio());
    }

    public function test_admin_can_update_room_cabang_and_jenis_room(): void
    {
        $room = Room::create([
            'nama_room' => 'Room 1',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_booth',
            'kapasitas' => 4,
            'status' => RoomStatus::AKTIF->value,
        ]);

        $payload = [
            'nama_room' => 'Room 1 Super',
            'cabang' => 'jalan_merdeka',
            'jenis_room' => 'photo_booth',
            'kapasitas' => 5,
            'deskripsi' => 'Dipindahkan ke Jalan Merdeka',
        ];

        $response = $this->actingAs($this->admin, 'admin')
            ->put(route('admin.studio.update', $room->id_room), $payload);

        $response->assertRedirect(route('admin.studio.index', ['tab' => 'jalan_merdeka']))
            ->assertSessionHas('success');

        $room->refresh();
        $this->assertEquals('Room 1 Super', $room->nama_room);
        $this->assertEquals('jalan_merdeka', $room->cabang);
        $this->assertEquals('Jalan Merdeka', $room->cabang_label);
        $this->assertEquals(5, $room->kapasitas);
    }

    public function test_public_landing_and_studio_pages_render_taste_skill_design(): void
    {
        Room::create([
            'nama_room' => 'Room 2',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 8,
            'status' => RoomStatus::AKTIF->value,
        ]);

        Room::create([
            'nama_room' => 'Room 1',
            'cabang' => 'jalan_merdeka',
            'jenis_room' => 'photo_booth',
            'kapasitas' => 4,
            'status' => RoomStatus::AKTIF->value,
        ]);

        $homeResponse = $this->get(route('home'));
        $homeResponse->assertOk()
            ->assertSee('data-type="place"', false)
            ->assertSee('data-enter', false)
            ->assertSee('data-moment="picture-develops"', false)
            ->assertSee('Cabang Batu 5')
            ->assertSee('Cabang Jalan Merdeka')
            ->assertSee('photo-f39702528-1280.jpg', false);

        $studioResponse = $this->get(route('studio.index'));
        $studioResponse->assertOk()
            ->assertSee('Cabang Batu 5')
            ->assertSee('Cabang Jalan Merdeka')
            ->assertSee('Bisa Booking')
            ->assertSee('Walk-In Only');
    }

    public function test_admin_can_create_edit_branch_and_sync_public_pages_and_booking_slots(): void
    {
        // Admin dapat melihat cabang awal hasil migrasi
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.branches.index'))
            ->assertOk()
            ->assertSee('Batu 5')
            ->assertSee('Jalan Merdeka');

        // Edit Cabang Batu 5 (ubah alamat, jam buka, & jam slot booking)
        $batuBranch = Branch::where('kode_cabang', 'batu_lima')->firstOrFail();

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.branches.update', $batuBranch->id_branch), [
                'nama_cabang' => 'Batu 5 Utama',
                'nama_studio' => 'Clicked Picked Studios Flagship',
                'alamat' => 'Jl. Raya Batu 5 Atas No. 88',
                'kota' => 'Tanjungpinang',
                'deskripsi' => 'Studio utama dengan pencahayaan baru.',
                'jam_buka_weekday' => '14:00',
                'jam_tutup_weekday' => '23:00',
                'jam_buka_weekend' => '10:00',
                'jam_tutup_weekend' => '23:00',
                'jam_slot_mulai' => '14:00',
                'jam_slot_selesai' => '17:00',
                'bisa_booking' => '1',
                'urutan' => 1,
                'google_maps_embed_url' => '<iframe src="https://www.google.com/maps/embed?pb=!1m18!test-batu"></iframe>',
            ])
            ->assertRedirect(route('admin.branches.index'))
            ->assertSessionHas('success');

        $batuBranch->refresh();
        $this->assertSame('https://www.google.com/maps/embed?pb=!1m18!test-batu', $batuBranch->google_maps_embed_url);

        // Tambah cabang baru ke-3 dan buat ruangan baru di cabang tersebut
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.branches.store'), [
                'nama_cabang' => 'Bintan Center',
                'nama_studio' => 'Clicked Picked Studios 3',
                'alamat' => 'Jl. DI Panjaitan Km. 9',
                'kota' => 'Tanjungpinang',
                'jam_buka_weekday' => '12:00',
                'jam_tutup_weekday' => '21:00',
                'jam_buka_weekend' => '10:00',
                'jam_tutup_weekend' => '22:00',
                'jam_slot_mulai' => '12:00',
                'jam_slot_selesai' => '20:00',
                'bisa_booking' => '1',
            ])
            ->assertRedirect(route('admin.branches.index'));

        $this->assertDatabaseHas('branches', [
            'kode_cabang' => 'bintan_center',
            'nama_studio' => 'Clicked Picked Studios 3',
            'alamat' => 'Jl. DI Panjaitan Km. 9',
        ]);

        $room = Room::create([
            'nama_room' => 'Room VIP',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 8,
            'harga_per_orang' => 35000,
            'durasi_menit' => 10,
            'jeda_booking_menit' => 30,
            'status' => RoomStatus::AKTIF->value,
        ]);

        // Halaman publik langsung mencerminkan perubahan dari tabel branches
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Jl. Raya Batu 5 Atas No. 88')
            ->assertSee('Clicked Picked Studios Flagship')
            ->assertSee('Bintan Center')
            ->assertSee('Clicked Picked Studios 3')
            ->assertSee('14.00 – 23.00 WIB')
            ->assertSee('https://www.google.com/maps/embed?pb=!1m18!test-batu', false)
            ->assertSee('https://www.google.com/maps/search/?api=1&query=')
            ->assertSee('Buka di Google Maps')
            ->assertDontSee('openstreetmap.org');

        $this->get(route('studio.show', $room->id_room))
            ->assertOk()
            ->assertSee('Jl. Raya Batu 5 Atas No. 88')
            ->assertSee('14.00 – 23.00 WIB');

        // Generator slot booking mengikuti jam_slot_mulai & jam_slot_selesai milik branch
        $targetDate = now()->addDays(2)->toDateString();
        $slots = collect($this->getJson(route('booking.slots', [
            'id_room' => $room->id_room,
            'tanggal_sesi' => $targetDate,
        ]))->assertOk()->json('data'));

        $this->assertNull($slots->firstWhere('jam_mulai', '10:00'));
        $this->assertNotNull($slots->firstWhere('jam_mulai', '14:00'));
        $this->assertNull($slots->firstWhere('jam_mulai', '18:00'));
    }

    public function test_admin_can_create_room_with_image_and_see_4_by_3_preview_on_create_and_edit(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.studio.create'))
            ->assertOk()
            ->assertSee('aspect-[4/3]')
            ->assertSee('Preview 4:3 (Beranda)');

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.studio.store'), [
                'nama_room' => 'Booth Pastel',
                'cabang' => 'jalan_merdeka',
                'jenis_room' => 'photo_booth',
                'kapasitas' => 4,
                'harga_per_orang' => 0,
                'durasi_menit' => 8,
                'jeda_booking_menit' => 30,
                'keterangan' => 'Backdrop Cream',
                'image' => UploadedFile::fake()->image('booth.jpg', 1200, 900),
            ])
            ->assertRedirect(route('admin.studio.index', ['tab' => 'jalan_merdeka']))
            ->assertSessionHas('success');

        $room = Room::with('images')->where('nama_room', 'Booth Pastel')->firstOrFail();
        $this->assertCount(1, $room->images);
        Storage::disk('public')->assertExists($room->images->first()->image_url);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.studio.edit', $room->id_room))
            ->assertOk()
            ->assertSee('aspect-[4/3]')
            ->assertSee('Foto Utama Beranda')
            ->assertSee('Backdrop Cream');
    }

    public function test_public_room_views_render_fit_images_and_interactive_zoom_controls(): void
    {
        $room = Room::create([
            'nama_room' => 'Room Panorama',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 6,
            'status' => RoomStatus::AKTIF->value,
        ]);

        $room->images()->createMany([
            ['image_url' => 'studio/' . $room->id_room . '/foto-1.jpg', 'keterangan' => 'Backdrop Utama'],
            ['image_url' => 'studio/' . $room->id_room . '/foto-2.jpg', 'keterangan' => 'Sudut Properti'],
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('m-zoom--fit')
            ->assertSee('img-skeleton')
            ->assertSee('data-room-slider')
            ->assertSee('data-slide-prev')
            ->assertSee('data-slide-next')
            ->assertSee('foto-1.jpg')
            ->assertSee('foto-2.jpg')
            ->assertSee('Detail Room');

        $this->get(route('studio.index'))
            ->assertOk()
            ->assertSee('m-zoom--fit')
            ->assertSee('img-skeleton')
            ->assertSee('data-room-slider')
            ->assertSee('foto-1.jpg')
            ->assertSee('foto-2.jpg');

        $this->get(route('studio.show', $room->id_room))
            ->assertOk()
            ->assertSee('studio-main-photo')
            ->assertSee('img-skeleton')
            ->assertSee('studio-gallery-json')
            ->assertSee('studio-prev-btn')
            ->assertSee('studio-next-btn')
            ->assertSee('data-thumb-url')
            ->assertSee('studio-fullscreen-btn')
            ->assertSee('studio-lightbox-modal')
            ->assertDontSee('studio-zoom-slider')
            ->assertDontSee('studio-fit-toggle')
            ->assertSee('Backdrop Utama')
            ->assertSee('Sudut Properti');
    }
}
