<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\EditStatus;
use App\Enums\RoomStatus;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\BookingDetail;
use App\Models\EditedPhoto;
use App\Models\PhotoEditRequest;
use App\Models\Room;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhotoEditTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;
    private Room $activeRoom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::create([
            'nama' => 'Admin Editor 1',
            'email' => 'editor1@clicked.studio',
            'password' => Hash::make('password123'),
            'no_hp' => '6281111111111',
            'is_active' => true,
        ]);

        $this->activeRoom = Room::create([
            'nama_room' => 'Studio Utama',
            'jenis_room' => 'photo_studio',
            'deskripsi' => 'Studio self-photo indoor',
            'kapasitas' => 6,
            'harga_per_orang' => 30000,
            'durasi_menit' => 8,
            'jeda_booking_menit' => 30,
            'status' => RoomStatus::AKTIF->value,
        ]);
    }

    public function test_qr_request_matches_active_booking_and_allows_multiple_requests(): void
    {
        $booking = Booking::create([
            'kode_booking' => 'BK-1234ABCD',
            'nama_pelanggan' => 'Budi Santoso',
            'no_hp_pelanggan' => '6281234567890',
            'tanggal_booking' => now()->toDateString(),
            'status_booking' => BookingStatus::CONFIRMED->value,
            'total_harga' => 150000,
        ]);

        $detail = BookingDetail::create([
            'id_booking' => $booking->id_booking,
            'id_room' => $this->activeRoom->id_room,
            'tanggal_sesi' => now()->toDateString(),
            'jam_mulai' => now()->subHour()->format('H:i'),
            'jam_selesai' => now()->format('H:i'),
            'jumlah_orang' => 2,
            'harga_satuan' => 30000,
            'harga' => 60000,
        ]);

        $payload = [
            'nama_pelanggan' => 'Budi Santoso',
            'nomor_wa' => '0812-3456-7890',
            'nomor_wa_confirmation' => '081234567890',
            'items' => [
                ['nama_file' => 'IMG_0010', 'instruksi_edit' => 'Cerahkan wajah'],
                ['nama_file' => 'IMG_0015', 'instruksi_edit' => 'Tone hangat'],
            ],
            'catatan' => 'Mohon natural',
            'persetujuan_data' => '1',
            'website' => '',
        ];

        $response1 = $this->post(route('edit-foto.store', $this->activeRoom->id_room), $payload);
        $response1->assertRedirect();

        $req1 = PhotoEditRequest::first();
        $this->assertNotNull($req1);
        $this->assertStringStartsWith('ED-', $req1->kode_request);
        $this->assertEquals($booking->id_booking, $req1->id_booking);
        $this->assertEquals($detail->id_detail, $req1->id_detail);
        $this->assertFalse($req1->perlu_dicek);
        $this->assertCount(2, $req1->items);

        // Request kedua pada booking yang sama harus tetap berhasil
        $response2 = $this->post(route('edit-foto.store', $this->activeRoom->id_room), $payload);
        $response2->assertRedirect();
        $this->assertEquals(2, PhotoEditRequest::where('id_booking', $booking->id_booking)->count());
    }

    public function test_qr_request_without_matching_booking_sets_perlu_dicek_true(): void
    {
        $payload = [
            'nama_pelanggan' => 'Siti Aminah',
            'nomor_wa' => '081398765432',
            'nomor_wa_confirmation' => '081398765432',
            'items' => [
                ['nama_file' => 'DSC_0099', 'instruksi_edit' => ''],
            ],
            'persetujuan_data' => '1',
            'website' => '',
        ];

        $response = $this->post(route('edit-foto.store', $this->activeRoom->id_room), $payload);
        $response->assertRedirect();

        $req = PhotoEditRequest::first();
        $this->assertNotNull($req);
        $this->assertNull($req->id_booking);
        $this->assertTrue($req->perlu_dicek);
    }

    public function test_inactive_room_rejects_qr_submission(): void
    {
        $inactiveRoom = Room::create([
            'nama_room' => 'Studio Nonaktif',
            'jenis_room' => 'Outdoor',
            'kapasitas' => 4,
            'status' => RoomStatus::NONAKTIF->value,
        ]);

        $getResponse = $this->get(route('edit-foto.form', $inactiveRoom->id_room));
        $getResponse->assertStatus(200);
        $getResponse->assertSee('Formulir Tidak Tersedia');

        $postResponse = $this->post(route('edit-foto.store', $inactiveRoom->id_room), [
            'nama_pelanggan' => 'Andi',
            'nomor_wa' => '081234567890',
            'nomor_wa_confirmation' => '081234567890',
            'items' => [['nama_file' => 'IMG_01']],
            'persetujuan_data' => '1',
        ]);

        $postResponse->assertSessionHas('error');
        $this->assertEquals(0, PhotoEditRequest::count());
    }

    public function test_public_status_page_masks_phone_and_hides_drive_link(): void
    {
        $editRequest = PhotoEditRequest::create([
            'kode_request' => 'ED-TEST9988',
            'id_room' => $this->activeRoom->id_room,
            'sumber' => 'qr',
            'nama_pelanggan' => 'Rina',
            'nomor_wa' => '6281234567890',
            'perlu_dicek' => false,
            'persetujuan_data' => true,
            'status_edit' => EditStatus::DIKIRIM->value,
            'drive_folder_id' => 'folder_secret_123',
            'drive_folder_url' => 'https://drive.google.com/drive/folders/secret_123',
        ]);

        // Test redirect dari /check-status
        $checkRes = $this->post(route('check-status.process'), ['kode' => 'ed-test9988']);
        $checkRes->assertRedirect(route('edit-foto.status', 'ED-TEST9988'));

        // Test halaman status publik
        $statusRes = $this->get(route('edit-foto.status', 'ED-TEST9988'));
        $statusRes->assertStatus(200);
        $statusRes->assertSee('ED-TEST9988');
        $statusRes->assertSee('62812****7890');
        $statusRes->assertDontSee('6281234567890');
        $statusRes->assertDontSee('https://drive.google.com/drive/folders/secret_123');
    }

    public function test_status_transitions_atomic_claim_and_reopen(): void
    {
        $admin2 = Admin::create([
            'nama' => 'Admin Editor 2',
            'email' => 'editor2@clicked.studio',
            'password' => Hash::make('password123'),
            'no_hp' => '6282222222222',
            'is_active' => true,
        ]);

        $editRequest = PhotoEditRequest::create([
            'kode_request' => 'ED-FLOW1234',
            'id_room' => $this->activeRoom->id_room,
            'sumber' => 'qr',
            'nama_pelanggan' => 'Dimas',
            'nomor_wa' => '6281234567899',
            'perlu_dicek' => true,
            'persetujuan_data' => true,
            'status_edit' => EditStatus::MENUNGGU_VERIFIKASI->value,
        ]);

        // 1. Terima request (menunggu_verifikasi -> pending)
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.accept', $editRequest->id_request))
            ->assertSessionHas('success');

        $editRequest->refresh();
        $this->assertEquals(EditStatus::PENDING, $editRequest->status_edit);
        $this->assertEquals($this->admin->id_admin, $editRequest->verified_by);

        // 2. Klaim atomik oleh Admin 1 berhasil, Admin 2 gagal
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.claim', $editRequest->id_request))
            ->assertSessionHas('success');

        $this->actingAs($admin2, 'admin')
            ->post(route('admin.edit-foto.claim', $editRequest->id_request))
            ->assertSessionHas('error');

        $editRequest->refresh();
        $this->assertEquals(EditStatus::DIPROSES, $editRequest->status_edit);
        $this->assertEquals($this->admin->id_admin, $editRequest->handled_by);

        // 3. Tandai selesai tanpa foto di Drive harus ditolak
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.complete', $editRequest->id_request))
            ->assertSessionHas('error');

        $this->assertEquals(EditStatus::DIPROSES, $editRequest->fresh()->status_edit);

        // Tambahkan 1 foto yang sudah terunggah ke Drive
        EditedPhoto::create([
            'id_request' => $editRequest->id_request,
            'nama_file' => 'IMG_0010_edit.jpg',
            'drive_file_id' => 'gdrive_file_001',
            'drive_url' => 'https://drive.google.com/file/d/gdrive_file_001/view',
            'mime_type' => 'image/jpeg',
            'ukuran_file' => 204800,
            'uploaded_at' => now(),
        ]);

        // Sekarang Tandai Selesai berhasil (diproses -> selesai)
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.complete', $editRequest->id_request))
            ->assertSessionHas('success');

        $this->assertEquals(EditStatus::SELESAI, $editRequest->fresh()->status_edit);

        // Buka kembali dari status 'selesai' harus ditolak (hanya boleh dari 'dikirim')
        $this->actingAs($admin2, 'admin')
            ->post(route('admin.edit-foto.reopen', $editRequest->id_request))
            ->assertSessionHas('error');

        // Simulasikan sudah terkirim -> buka kembali oleh Admin 2 berhasil
        $editRequest->update(['status_edit' => EditStatus::DIKIRIM->value]);

        $this->actingAs($admin2, 'admin')
            ->post(route('admin.edit-foto.reopen', $editRequest->id_request))
            ->assertSessionHas('success');

        $editRequest->refresh();
        $this->assertEquals(EditStatus::DIPROSES, $editRequest->status_edit);
        $this->assertEquals($admin2->id_admin, $editRequest->handled_by);
    }

    public function test_frame_selection_and_admin_photo_upload_and_wa_delivery(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $frame = \App\Models\Frame::create([
            'kode_frame' => 'FR-TEST02',
            'nama_frame' => 'Studio Duo Frame',
            'jumlah_slot' => 2,
            'is_active' => true,
        ]);

        // 1. Pelanggan submit QR dengan memilih Frame FR-TEST02 (2 slot) dan 2 kode foto dari Drive
        $res = $this->post(route('edit-foto.store', $this->activeRoom->id_room), [
            'nama_pelanggan' => 'Sinta Studio',
            'nomor_wa' => '081277776666',
            'nomor_wa_confirmation' => '081277776666',
            'jenis_layanan' => 'foto_frame',
            'id_frame' => $frame->id_frame,
            'jumlah_slot' => 2,
            'items' => [
                ['nama_file' => 'Kode 1', 'instruksi_edit' => 'Slot atas'],
                ['nama_file' => 'Kode 2', 'instruksi_edit' => 'Slot bawah'],
            ],
            'persetujuan_data' => '1',
        ]);

        $req = PhotoEditRequest::where('nama_pelanggan', 'Sinta Studio')->first();
        $this->assertNotNull($req);
        $this->assertEquals('foto_frame', $req->jenis_layanan);
        $this->assertEquals($frame->id_frame, $req->id_frame);
        $this->assertEquals(2, $req->jumlah_slot);

        // 2. Admin terima & ambil request (menunggu_verifikasi -> pending -> diproses)
        $this->actingAs($this->admin, 'admin')->post(route('admin.edit-foto.accept', $req->id_request));
        $this->actingAs($this->admin, 'admin')->post(route('admin.edit-foto.claim', $req->id_request));
        $this->assertEquals(EditStatus::DIPROSES, $req->fresh()->status_edit);

        // 3. Admin upload hasil Foto + Frame
        $fakeFile = \Illuminate\Http\UploadedFile::fake()->create('hasil_frame_sinta.jpg', 500, 'image/jpeg');
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.upload', $req->id_request), [
                'kategori_hasil' => 'foto_frame',
                'photos' => [$fakeFile],
            ])
            ->assertSessionHas('success');

        $this->assertEquals(1, $req->editedPhotos()->count());
        $this->assertEquals('foto_frame', $req->editedPhotos()->first()->kategori_hasil);

        // 4. Admin tandai selesai & kirim WA
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.complete', $req->id_request))
            ->assertSessionHas('success');
        $this->assertEquals(EditStatus::SELESAI, $req->fresh()->status_edit);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.send-wa', $req->id_request), [
                'pesan' => 'Halo Sinta, ini hasil Foto + Frame kamu!',
            ])
            ->assertSessionHas('success')
            ->assertSessionHas('wa_redirect_url');

        $this->assertEquals(EditStatus::DIKIRIM, $req->fresh()->status_edit);
    }

    public function test_unauthenticated_guest_accessing_admin_redirects_to_admin_login(): void
    {
        $this->get('/admin')
            ->assertRedirect(route('admin.login'));

        $this->get('/admin/edit-foto')
            ->assertRedirect(route('admin.login'));

        $dashBooking = Booking::create([
            'kode_booking' => 'BK-DASH01',
            'nama_pelanggan' => 'Dina Kartika',
            'no_hp_pelanggan' => '6281999999999',
            'tanggal_booking' => now()->toDateString(),
            'status_booking' => BookingStatus::CONFIRMED->value,
            'total_harga' => 90000,
        ]);

        BookingDetail::create([
            'id_booking' => $dashBooking->id_booking,
            'id_room' => $this->activeRoom->id_room,
            'tanggal_sesi' => now()->toDateString(),
            'jam_mulai' => '15:00:00',
            'jam_selesai' => '15:10:00',
            'jumlah_orang' => 3,
            'harga_satuan' => 30000,
            'harga' => 90000,
        ]);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Studio')
            ->assertSee('Aktivitas 7 Hari Terakhir')
            ->assertSee('Jadwal Sesi Terdekat')
            ->assertSee('BK-DASH01')
            ->assertSee('Dina Kartika')
            ->assertSee('1 / 1 Ruang')
            ->assertSee('Booking Terbaru');
    }

    public function test_admin_can_update_studio_pricing_and_durations(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.studio.update', $this->activeRoom->id_room), [
                'nama_room' => 'Studio Utama',
                'cabang' => 'batu_lima',
                'jenis_room' => 'photo_studio',
                'kapasitas' => 8,
                'harga_per_orang' => 45000,
                'durasi_menit' => 10,
                'jeda_booking_menit' => 30,
                'deskripsi' => 'Studio dengan tarif per orang baru',
            ])
            ->assertRedirect(route('admin.studio.index', ['tab' => 'batu_lima']))
            ->assertSessionHas('success');

        $this->activeRoom->refresh();
        $this->assertEquals(8, $this->activeRoom->kapasitas);
        $this->assertEquals(45000, (int) $this->activeRoom->harga_per_orang);
        $this->assertEquals(10, $this->activeRoom->durasi_menit);
        $this->assertEquals(30, $this->activeRoom->jeda_booking_menit);
        $this->assertEquals('Studio dengan tarif per orang baru', $this->activeRoom->deskripsi);
    }

    public function test_qr_form_autofills_active_confirmed_session_and_resets_after_submission(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 10, 12, 0));

        try {
            // Sesi sebelumnya jam 09:00 yang tidak mengirim edit foto
            $prevBooking = Booking::create([
                'kode_booking' => 'BK-PREV0900',
                'nama_pelanggan' => 'Budi Pagi',
                'no_hp_pelanggan' => '628111222333',
                'tanggal_booking' => now()->toDateString(),
                'status_booking' => BookingStatus::CONFIRMED->value,
                'total_harga' => 60000,
            ]);
            BookingDetail::create([
                'id_booking' => $prevBooking->id_booking,
                'id_room' => $this->activeRoom->id_room,
                'tanggal_sesi' => now()->toDateString(),
                'jam_mulai' => '09:00',
                'jam_selesai' => '09:08',
                'jam_blok_selesai' => '09:30',
                'jumlah_orang' => 2,
                'harga_satuan' => 30000,
                'harga' => 60000,
            ]);

            // Sesi aktif/baru selesai jam 10:00
            $activeBooking = Booking::create([
                'kode_booking' => 'BK-ACTIVE10',
                'nama_pelanggan' => 'Ayu Lestari',
                'no_hp_pelanggan' => '6281234509876',
                'tanggal_booking' => now()->toDateString(),
                'status_booking' => BookingStatus::CONFIRMED->value,
                'total_harga' => 90000,
            ]);
            $activeDetail = BookingDetail::create([
                'id_booking' => $activeBooking->id_booking,
                'id_room' => $this->activeRoom->id_room,
                'tanggal_sesi' => now()->toDateString(),
                'jam_mulai' => '10:00',
                'jam_selesai' => '10:08',
                'jam_blok_selesai' => '10:30',
                'jumlah_orang' => 3,
                'harga_satuan' => 30000,
                'harga' => 90000,
            ]);

            // Scan QR pertama kali: data sesi aktif otomatis terisi
            $this->get(route('edit-foto.form', $this->activeRoom->id_room))
                ->assertOk()
                ->assertSee('Data Sesi Aktif Terisi Otomatis')
                ->assertSee('BK-ACTIVE10')
                ->assertSee('Ayu Lestari')
                ->assertSee('081234509876');

            // Pelanggan submit form request edit foto
            $this->post(route('edit-foto.store', $this->activeRoom->id_room), [
                'nama_pelanggan' => 'Ayu Lestari',
                'nomor_wa' => '081234509876',
                'nomor_wa_confirmation' => '081234509876',
                'jenis_layanan' => 'foto_frame',
                'items' => [
                    ['nama_file' => 'DSC_0101', 'instruksi_edit' => 'Cerahkan sedikit'],
                ],
                'persetujuan_data' => '1',
                'website' => '',
            ])->assertRedirect();

            $this->assertDatabaseHas('photo_edit_requests', [
                'id_booking' => $activeBooking->id_booking,
                'id_detail' => $activeDetail->id_detail,
            ]);

            // Scan QR lagi setelah dikirim: form reset kembali kosong (tidak mundur ke sesi 09:00)
            $this->get(route('edit-foto.form', $this->activeRoom->id_room))
                ->assertOk()
                ->assertDontSee('Data Sesi Aktif Terisi Otomatis')
                ->assertDontSee('Ayu Lestari')
                ->assertDontSee('Budi Pagi');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_qr_form_does_not_autofill_pending_or_future_day_booking(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 10, 12, 0));

        try {
            $pendingBooking = Booking::create([
                'kode_booking' => 'BK-PEND001',
                'nama_pelanggan' => 'Tamu Belum Bayar',
                'no_hp_pelanggan' => '628199998888',
                'tanggal_booking' => now()->toDateString(),
                'status_booking' => BookingStatus::PENDING->value,
                'total_harga' => 30000,
            ]);
            BookingDetail::create([
                'id_booking' => $pendingBooking->id_booking,
                'id_room' => $this->activeRoom->id_room,
                'tanggal_sesi' => now()->toDateString(),
                'jam_mulai' => '10:00',
                'jam_selesai' => '10:08',
                'jam_blok_selesai' => '10:30',
                'jumlah_orang' => 1,
                'harga_satuan' => 30000,
                'harga' => 30000,
            ]);

            $tomorrowBooking = Booking::create([
                'kode_booking' => 'BK-TOMORROW',
                'nama_pelanggan' => 'Tamu Besok',
                'no_hp_pelanggan' => '628177776666',
                'tanggal_booking' => now()->toDateString(),
                'status_booking' => BookingStatus::CONFIRMED->value,
                'total_harga' => 30000,
            ]);
            BookingDetail::create([
                'id_booking' => $tomorrowBooking->id_booking,
                'id_room' => $this->activeRoom->id_room,
                'tanggal_sesi' => now()->addDay()->toDateString(),
                'jam_mulai' => '10:00',
                'jam_selesai' => '10:08',
                'jam_blok_selesai' => '10:30',
                'jumlah_orang' => 1,
                'harga_satuan' => 30000,
                'harga' => 30000,
            ]);

            $this->get(route('edit-foto.form', $this->activeRoom->id_room))
                ->assertOk()
                ->assertDontSee('Data Sesi Aktif Terisi Otomatis')
                ->assertDontSee('Tamu Belum Bayar')
                ->assertDontSee('Tamu Besok');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_qr_form_autofills_booking_recently_marked_done_by_admin_and_resets_after_submit(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 16, 40, 0));

        try {
            $booking = Booking::create([
                'kode_booking' => 'BK-DONE345',
                'nama_pelanggan' => 'Mas Rusdi',
                'no_hp_pelanggan' => '6285282530736',
                'tanggal_booking' => now()->toDateString(),
                'status_booking' => BookingStatus::CONFIRMED->value,
                'total_harga' => 120000,
            ]);
            $detail = BookingDetail::create([
                'id_booking' => $booking->id_booking,
                'id_room' => $this->activeRoom->id_room,
                'tanggal_sesi' => now()->addDay()->toDateString(),
                'jam_mulai' => '08:30',
                'jam_selesai' => '08:38',
                'jam_blok_selesai' => '09:00',
                'jumlah_orang' => 4,
                'harga_satuan' => 30000,
                'harga' => 120000,
            ]);

            // Sebelum ditandai selesai (dan jadwal masih besok): tidak prefill
            $this->get(route('edit-foto.form', $this->activeRoom->id_room))
                ->assertOk()
                ->assertDontSee('Mas Rusdi');

            // Admin mengubah status menjadi Selesai (Done)
            $this->actingAs($this->admin, 'admin')
                ->patch(route('admin.booking.status', $booking->id_booking), [
                    'status' => BookingStatus::DONE->value,
                ])
                ->assertRedirect();

            // Scan QR langsung otomatis mengisi Mas Rusdi
            $this->get(route('edit-foto.form', $this->activeRoom->id_room))
                ->assertOk()
                ->assertSee('Data Sesi Aktif Terisi Otomatis')
                ->assertSee('BK-DONE345')
                ->assertSee('Mas Rusdi')
                ->assertSee('085282530736');

            // Pelanggan mengirim request -> tertaut ke booking & detail, lalu scan ulang reset ke kosong
            $this->post(route('edit-foto.store', $this->activeRoom->id_room), [
                'nama_pelanggan' => 'Mas Rusdi',
                'nomor_wa' => '085282530736',
                'nomor_wa_confirmation' => '085282530736',
                'jenis_layanan' => 'foto_frame',
                'items' => [
                    ['nama_file' => 'IMG_2001', 'instruksi_edit' => 'Natural'],
                ],
                'persetujuan_data' => '1',
                'website' => '',
            ])->assertRedirect();

            $this->assertDatabaseHas('photo_edit_requests', [
                'id_booking' => $booking->id_booking,
                'id_detail' => $detail->id_detail,
            ]);

            $this->get(route('edit-foto.form', $this->activeRoom->id_room))
                ->assertOk()
                ->assertDontSee('Data Sesi Aktif Terisi Otomatis')
                ->assertDontSee('Mas Rusdi');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_edit_foto_show_and_create_display_frame_preview(): void
    {
        $frameWithImage = \App\Models\Frame::create([
            'kode_frame' => 'FR-PREV01',
            'nama_frame' => 'Classic Cream Preview',
            'jumlah_slot' => 2,
            'warna_aksen' => '#f3f0e8',
            'preview_path' => 'frames/fr-01-minimalist-cream.svg',
            'deskripsi' => 'Frame 2 slot dengan preview SVG',
            'is_active' => true,
        ]);

        $frameAccentOnly = \App\Models\Frame::create([
            'kode_frame' => 'FR-ACC02',
            'nama_frame' => 'Solid Burgundy Strip',
            'jumlah_slot' => 3,
            'warna_aksen' => '#7b2631',
            'preview_path' => null,
            'is_active' => true,
        ]);

        $reqWithImage = PhotoEditRequest::create([
            'kode_request' => 'ED-PREV001',
            'id_room' => $this->activeRoom->id_room,
            'jenis_layanan' => 'foto_frame',
            'id_frame' => $frameWithImage->id_frame,
            'jumlah_slot' => 2,
            'sumber' => 'qr',
            'nama_pelanggan' => 'Rani Preview',
            'nomor_wa' => '6281234560001',
            'persetujuan_data' => true,
            'status_edit' => EditStatus::DIPROSES->value,
            'handled_by' => $this->admin->id_admin,
        ]);

        $reqAccentOnly = PhotoEditRequest::create([
            'kode_request' => 'ED-PREV002',
            'id_room' => $this->activeRoom->id_room,
            'jenis_layanan' => 'foto_frame',
            'id_frame' => $frameAccentOnly->id_frame,
            'jumlah_slot' => 3,
            'sumber' => 'qr',
            'nama_pelanggan' => 'Dito Accent',
            'nomor_wa' => '6281234560002',
            'persetujuan_data' => true,
            'status_edit' => EditStatus::DIPROSES->value,
            'handled_by' => $this->admin->id_admin,
        ]);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.edit-foto.show', $reqWithImage->id_request))
            ->assertOk()
            ->assertSee('frames/fr-01-minimalist-cream.svg', false)
            ->assertSee('Perbesar Preview Frame')
            ->assertSee('admin-preview-modal')
            ->assertSee('Frame 2 slot dengan preview SVG');

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.edit-foto.show', $reqAccentOnly->id_request))
            ->assertOk()
            ->assertSee('background-color: #7b2631', false)
            ->assertDontSee('Perbesar Preview Frame');

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.edit-foto.create'))
            ->assertOk()
            ->assertSee('admin-frame-preview-box')
            ->assertSee('data-preview-url=', false);
    }
}
