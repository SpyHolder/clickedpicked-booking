<?php

namespace Tests\Feature;

use App\Contracts\DriveStorage;
use App\Enums\BookingStatus;
use App\Enums\CabangStudio;
use App\Enums\EditStatus;
use App\Enums\JenisRoom;
use App\Enums\PaymentStatus;
use App\Enums\RequestSource;
use App\Enums\RoomStatus;
use App\Jobs\UploadToDriveJob;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\BookingDetail;
use App\Models\EditedPhoto;
use App\Models\EditRequestItem;
use App\Models\Payment;
use App\Models\PhotoEditRequest;
use App\Models\Room;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Tests\TestCase;

class GoogleDriveIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        // Pastikan kredensial env host tidak bocor ke test kecuali diatur eksplisit per skenario
        config([
            'services.google_drive' => [
                'client_id' => null,
                'client_secret' => null,
                'refresh_token' => null,
                'client_email' => null,
                'private_key' => null,
                'folder_id' => null,
                'raw_folder_id' => null,
            ],
        ]);

        $this->admin = Admin::create([
            'nama' => 'Admin Drive',
            'email' => 'admin-drive@clicked.studio',
            'password' => Hash::make('password123'),
            'no_hp' => '6281111111112',
            'is_active' => true,
        ]);
    }

    public function test_oauth_connect_redirects_to_google_and_stores_state(): void
    {
        config([
            'services.google_drive.client_id' => 'client-id-123',
            'services.google_drive.client_secret' => 'client-secret-xyz',
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.settings.google-drive.connect'));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');

        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        $this->assertStringContainsString('client_id=client-id-123', $location);
        $this->assertStringContainsString('access_type=offline', $location);
        $this->assertStringContainsString('prompt=consent', $location);
        $this->assertStringContainsString(urlencode('https://www.googleapis.com/auth/drive'), $location);
        $response->assertSessionHas('google_drive_oauth_state');
    }

    public function test_oauth_callback_rejects_invalid_state(): void
    {
        config([
            'services.google_drive.client_id' => 'client-id-123',
            'services.google_drive.client_secret' => 'client-secret-xyz',
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->withSession(['google_drive_oauth_state' => 'expected-state'])
            ->get(route('admin.settings.google-drive.callback', [
                'state' => 'wrong-state',
                'code' => 'some-code',
            ]));

        $response->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('error');

        $this->assertNull(Setting::getValue('google_drive_refresh_token'));
    }

    public function test_oauth_callback_exchanges_code_saves_encrypted_token_and_disconnects(): void
    {
        config([
            'services.google_drive.client_id' => 'client-id-123',
            'services.google_drive.client_secret' => 'client-secret-xyz',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.fake-access-token',
                'refresh_token' => '1//fake-refresh-token',
                'expires_in' => 3600,
            ], 200),
            'https://www.googleapis.com/drive/v3/about*' => Http::response([
                'user' => [
                    'emailAddress' => 'clickedpicked@gmail.com',
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->withSession(['google_drive_oauth_state' => 'valid-state-token'])
            ->get(route('admin.settings.google-drive.callback', [
                'state' => 'valid-state-token',
                'code' => 'auth-code-999',
            ]));

        $response->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('success');

        $encryptedToken = Setting::getValue('google_drive_refresh_token');
        $this->assertNotEmpty($encryptedToken);
        $this->assertSame('1//fake-refresh-token', Crypt::decryptString((string) $encryptedToken));
        $this->assertSame('clickedpicked@gmail.com', Setting::getValue('google_drive_account_email'));

        $drive = app(DriveStorage::class);
        $this->assertTrue($drive->isConfigured());

        $status = $drive->getConnectionStatus();
        $this->assertSame('oauth', $status['mode']);
        $this->assertSame('clickedpicked@gmail.com', $status['email']);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Terhubung (OAuth 2.0)')
            ->assertSee('clickedpicked@gmail.com');

        // Putuskan koneksi OAuth
        $disconnect = $this->actingAs($this->admin, 'admin')
            ->delete(route('admin.settings.google-drive.disconnect'));

        $disconnect->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('success');

        $this->assertNull(Setting::getValue('google_drive_refresh_token'));
        $this->assertNull(Setting::getValue('google_drive_account_email'));
        $this->assertFalse(app(DriveStorage::class)->isConfigured());
    }

    public function test_upload_photos_queues_drive_job_and_completes_via_google_drive_api(): void
    {
        config([
            'services.google_drive.client_id' => 'client-id-123',
            'services.google_drive.client_secret' => 'client-secret-xyz',
            'services.google_drive.refresh_token' => '1//refresh-xyz',
            'services.google_drive.folder_id' => 'parent-folder-id-1',
        ]);

        Storage::fake('private');
        Queue::fake();

        $editRequest = $this->createProcessingEditRequest();
        $photoFile = UploadedFile::fake()->image('hasil_studio_01.jpg', 800, 1000);

        $uploadResp = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.upload', $editRequest->id_request), [
                'photos' => [$photoFile],
                'kategori_hasil' => 'foto_frame',
            ]);

        $uploadResp->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushed(UploadToDriveJob::class, 1);

        $photo = EditedPhoto::where('id_request', $editRequest->id_request)->firstOrFail();
        $this->assertNull($photo->drive_file_id);
        $this->assertStringStartsWith('temp:', (string) $photo->drive_url);

        $tempPath = substr((string) $photo->drive_url, 5);
        Storage::disk('private')->assertExists($tempPath);

        // Cek endpoint JSON status saat masih antre
        $this->actingAs($this->admin, 'admin')
            ->getJson(route('admin.edit-foto.status', $editRequest->id_request))
            ->assertOk()
            ->assertJson([
                'has_pending' => true,
            ])
            ->assertJsonPath('photos.0.state', 'uploading');

        // Jalankan UploadToDriveJob dengan mock Google Drive API
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.upload-token',
                'expires_in' => 3600,
            ], 200),
            'https://www.googleapis.com/drive/v3/files?*' => Http::response([
                'id' => 'drive-folder-123',
                'webViewLink' => 'https://drive.google.com/drive/folders/drive-folder-123',
            ], 200),
            'https://www.googleapis.com/drive/v3/files/drive-folder-123/permissions?*' => Http::response([
                'id' => 'anyoneWithLink',
                'role' => 'reader',
                'type' => 'anyone',
            ], 200),
            'https://www.googleapis.com/upload/drive/v3/files?*' => Http::response([
                'id' => 'drive-file-456',
                'webViewLink' => 'https://drive.google.com/file/d/drive-file-456/view',
            ], 200),
            'https://www.googleapis.com/drive/v3/files/drive-file-456?*' => Http::response('', 204),
        ]);

        (new UploadToDriveJob($photo->id_photo, $tempPath))->handle(app(DriveStorage::class));

        $editRequest->refresh();
        $photo->refresh();

        $this->assertSame('drive-folder-123', $editRequest->drive_folder_id);
        $this->assertSame('https://drive.google.com/drive/folders/drive-folder-123', $editRequest->drive_folder_url);
        $this->assertSame('drive-file-456', $photo->drive_file_id);
        $this->assertSame('https://drive.google.com/file/d/drive-file-456/view', $photo->drive_url);
        $this->assertNotNull($photo->uploaded_at);
        Storage::disk('private')->assertMissing($tempPath);

        Http::assertSent(function (HttpClientRequest $req) {
            return $req->method() === 'POST'
                && str_contains($req->url(), 'www.googleapis.com/drive/v3/files')
                && ($req->data()['name'] ?? null) === 'ED-DRV12345 - Sinta Dewi'
                && ($req->data()['parents'] ?? null) === ['parent-folder-id-1'];
        });

        // Cek endpoint status setelah unggahan selesai
        $this->actingAs($this->admin, 'admin')
            ->getJson(route('admin.edit-foto.status', $editRequest->id_request))
            ->assertOk()
            ->assertJson([
                'has_pending' => false,
                'drive_folder_url' => 'https://drive.google.com/drive/folders/drive-folder-123',
            ])
            ->assertJsonPath('photos.0.state', 'drive');

        // Hapus foto juga mengirim DELETE ke Drive API
        $this->actingAs($this->admin, 'admin')
            ->delete(route('admin.edit-foto.photo.destroy', [$editRequest->id_request, $photo->id_photo]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('edited_photos', ['id_photo' => $photo->id_photo]);
        Http::assertSent(fn (HttpClientRequest $req) => $req->method() === 'DELETE'
            && str_contains($req->url(), 'www.googleapis.com/drive/v3/files/drive-file-456'));
    }

    public function test_failed_drive_upload_marks_failed_and_admin_can_retry(): void
    {
        config([
            'services.google_drive.client_id' => 'client-id-123',
            'services.google_drive.client_secret' => 'client-secret-xyz',
            'services.google_drive.refresh_token' => '1//refresh-xyz',
        ]);

        Storage::fake('private');

        $editRequest = $this->createProcessingEditRequest();
        $localPath = 'temp-edited/' . $editRequest->kode_request . '/photo_fail.jpg';
        Storage::disk('private')->put($localPath, 'dummy-binary');

        $photo = EditedPhoto::create([
            'id_request' => $editRequest->id_request,
            'kategori_hasil' => 'foto_frame',
            'nama_file' => 'photo_fail.jpg',
            'drive_file_id' => null,
            'drive_url' => 'temp:' . $localPath,
            'mime_type' => 'image/jpeg',
            'ukuran_file' => 12,
            'uploaded_at' => null,
        ]);

        $job = new UploadToDriveJob($photo->id_photo, $localPath);
        $job->failed(new RuntimeException('Simulated network timeout'));

        $photo->refresh();
        $this->assertSame('failed:' . $localPath, $photo->drive_url);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.edit-foto.show', $editRequest->id_request))
            ->assertOk()
            ->assertSee('Gagal Mengunggah')
            ->assertSee('Coba Lagi');

        Queue::fake();

        $retryResp = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.photo.retry', [$editRequest->id_request, $photo->id_photo]));

        $retryResp->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushed(UploadToDriveJob::class, 1);
        $this->assertSame('temp:' . $localPath, $photo->fresh()->drive_url);
    }

    public function test_admin_can_sync_existing_local_photos_to_google_drive(): void
    {
        config([
            'services.google_drive.client_id' => 'client-id-123',
            'services.google_drive.client_secret' => 'client-secret-xyz',
            'services.google_drive.refresh_token' => '1//refresh-xyz',
        ]);

        Storage::fake('public');
        Storage::fake('private');
        Queue::fake();

        $editRequest = $this->createProcessingEditRequest('ED-SYNC001');
        $editRequest->update([
            'drive_folder_id' => 'local-folder:ED-SYNC001',
            'drive_folder_url' => route('edit-foto.status', 'ED-SYNC001'),
        ]);

        $publicPath = 'edited-photos/ED-SYNC001/local_photo.jpg';
        Storage::disk('public')->put($publicPath, 'fake-image-content');

        $photo = EditedPhoto::create([
            'id_request' => $editRequest->id_request,
            'kategori_hasil' => 'foto_frame',
            'nama_file' => 'local_photo.jpg',
            'drive_file_id' => 'local:' . $publicPath,
            'drive_url' => asset('storage/' . $publicPath),
            'mime_type' => 'image/jpeg',
            'ukuran_file' => 18,
            'uploaded_at' => now(),
        ]);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.edit-foto.show', $editRequest->id_request))
            ->assertOk()
            ->assertSee('Kirim 1 Foto ke Google Drive');

        $syncResp = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.sync-drive', $editRequest->id_request));

        $syncResp->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushed(UploadToDriveJob::class, 1);
        Storage::disk('public')->assertMissing($publicPath);

        $editRequest->refresh();
        $photo->refresh();

        $this->assertNull($editRequest->drive_folder_id);
        $this->assertNull($editRequest->drive_folder_url);
        $this->assertNull($photo->drive_file_id);
        $this->assertStringStartsWith('temp:', (string) $photo->drive_url);
        Storage::disk('private')->assertExists(substr((string) $photo->drive_url, 5));
    }

    public function test_service_account_jwt_token_exchange_works(): void
    {
        $opensslOptions = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        $windowsCnf = dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf';
        if (file_exists($windowsCnf)) {
            $opensslOptions['config'] = $windowsCnf;
        }

        $keyResource = openssl_pkey_new($opensslOptions);
        $this->assertNotFalse($keyResource);

        $privateKeyPem = '';
        openssl_pkey_export($keyResource, $privateKeyPem, null, $opensslOptions);
        $this->assertNotEmpty($privateKeyPem);

        config([
            'services.google_drive.client_email' => 'drive-bot@studio-project.iam.gserviceaccount.com',
            'services.google_drive.private_key' => $privateKeyPem,
            'services.google_drive.folder_id' => 'shared-drive-folder',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.service-account-token',
                'expires_in' => 3600,
            ], 200),
            'https://www.googleapis.com/drive/v3/files?*' => Http::response([
                'id' => 'sa-folder-77',
                'webViewLink' => 'https://drive.google.com/drive/folders/sa-folder-77',
            ], 200),
            'https://www.googleapis.com/drive/v3/files/sa-folder-77/permissions?*' => Http::response([
                'id' => 'anyoneWithLink',
            ], 200),
        ]);

        $drive = app(DriveStorage::class);
        $this->assertTrue($drive->isConfigured());
        $this->assertSame('service_account', $drive->getConnectionStatus()['mode']);

        $editRequest = $this->createProcessingEditRequest('ED-SA999999');
        $folder = $drive->ensureRequestFolder($editRequest);

        $this->assertSame('sa-folder-77', $folder['folder_id']);
        Http::assertSent(function (HttpClientRequest $req) {
            return $req->url() === 'https://oauth2.googleapis.com/token'
                && ($req->data()['grant_type'] ?? null) === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && !empty($req->data()['assertion']);
        });
    }

    public function test_admin_can_save_separate_raw_folder_id_in_settings(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.settings.google-drive.raw-folder'), [
                'google_drive_raw_folder_id' => 'https://drive.google.com/drive/folders/RAW_PARENT_99?usp=sharing',
            ])
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('success');

        $this->assertSame('RAW_PARENT_99', Setting::getValue('google_drive_raw_folder_id'));
    }

    public function test_admin_can_save_edited_folder_id_in_settings_and_drive_uses_it(): void
    {
        config([
            'services.google_drive.client_id' => 'client-id-123',
            'services.google_drive.client_secret' => 'client-secret-xyz',
            'services.google_drive.refresh_token' => '1//refresh-xyz',
            'services.google_drive.folder_id' => 'ENV_EDITED_FALLBACK',
        ]);

        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.settings.google-drive.edited-folder'), [
                'google_drive_folder_id' => 'https://drive.google.com/drive/folders/EDITED_CUSTOM_77?usp=sharing',
            ])
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('success');

        $this->assertSame('EDITED_CUSTOM_77', Setting::getValue('google_drive_folder_id'));

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.edited-token',
                'expires_in' => 3600,
            ], 200),
            'https://www.googleapis.com/drive/v3/files?*' => Http::response([
                'id' => 'edited-sub-77',
                'webViewLink' => 'https://drive.google.com/drive/folders/edited-sub-77',
            ], 200),
            'https://www.googleapis.com/drive/v3/files/edited-sub-77/permissions?*' => Http::response(['id' => 'perm-anyone'], 200),
        ]);

        $editRequest = $this->createProcessingEditRequest('ED-SET7777');
        $folder = app(DriveStorage::class)->ensureRequestFolder($editRequest);

        $this->assertSame('edited-sub-77', $folder['folder_id']);
        Http::assertSent(function (HttpClientRequest $req) {
            return $req->method() === 'POST'
                && str_contains($req->url(), 'www.googleapis.com/drive/v3/files?')
                && ($req->data()['parents'] ?? null) === ['EDITED_CUSTOM_77'];
        });

        // Kosongkan pengaturan -> fallback ke .env
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.settings.google-drive.edited-folder'), [
                'google_drive_folder_id' => '',
            ])
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('success');

        $this->assertNull(Setting::where('key', 'google_drive_folder_id')->first());
        $this->assertSame('ENV_EDITED_FALLBACK', app(DriveStorage::class)->getEditedFolderId());
    }

    public function test_verifying_payment_creates_hierarchical_private_raw_folder_and_reuses_room_and_date_folders(): void
    {
        config([
            'services.google_drive.client_id' => 'client-id-123',
            'services.google_drive.client_secret' => 'client-secret-xyz',
            'services.google_drive.refresh_token' => '1//refresh-xyz',
        ]);
        Setting::setValue('google_drive_raw_folder_id', 'RAW_ROOT_99', 'text', 'Folder Raw Induk');

        $room2 = Room::create([
            'nama_room' => 'Room 2',
            'cabang' => CabangStudio::BATU_LIMA->value,
            'jenis_room' => JenisRoom::PHOTO_STUDIO->value,
            'kapasitas' => 8,
            'harga_per_orang' => 30000,
            'durasi_menit' => 8,
            'jeda_booking_menit' => 30,
            'status' => RoomStatus::AKTIF->value,
        ]);

        $sessionDate = Carbon::create(2026, 12, 2);

        $booking1 = Booking::create([
            'kode_booking' => 'BK-RAW001',
            'nama_pelanggan' => 'Tari Wulandari',
            'no_hp_pelanggan' => '6281234001122',
            'tanggal_booking' => $sessionDate->toDateString(),
            'status_booking' => BookingStatus::PENDING->value,
            'total_harga' => 60000,
        ]);
        BookingDetail::create([
            'id_booking' => $booking1->id_booking,
            'id_room' => $room2->id_room,
            'tanggal_sesi' => $sessionDate->toDateString(),
            'jam_mulai' => '09:00',
            'jam_selesai' => '09:08',
            'jam_blok_selesai' => '09:30',
            'jumlah_orang' => 2,
            'harga_satuan' => 30000,
            'harga' => 60000,
        ]);
        $payment1 = Payment::create([
            'id_booking' => $booking1->id_booking,
            'jenis_pembayaran' => 'booking',
            'metode_pembayaran' => 'qris',
            'jumlah_bayar' => 60000,
            'tanggal_bayar' => $sessionDate->toDateString(),
            'status_pembayaran' => PaymentStatus::PENDING->value,
        ]);

        $booking2 = Booking::create([
            'kode_booking' => 'BK-RAW002',
            'nama_pelanggan' => 'Budi Pratama',
            'no_hp_pelanggan' => '6281234001199',
            'tanggal_booking' => $sessionDate->toDateString(),
            'status_booking' => BookingStatus::PENDING->value,
            'total_harga' => 30000,
        ]);
        BookingDetail::create([
            'id_booking' => $booking2->id_booking,
            'id_room' => $room2->id_room,
            'tanggal_sesi' => $sessionDate->toDateString(),
            'jam_mulai' => '09:30',
            'jam_selesai' => '09:38',
            'jam_blok_selesai' => '10:00',
            'jumlah_orang' => 1,
            'harga_satuan' => 30000,
            'harga' => 30000,
        ]);
        $payment2 = Payment::create([
            'id_booking' => $booking2->id_booking,
            'jenis_pembayaran' => 'booking',
            'metode_pembayaran' => 'qris',
            'jumlah_bayar' => 30000,
            'tanggal_bayar' => $sessionDate->toDateString(),
            'status_pembayaran' => PaymentStatus::PENDING->value,
        ]);

        $createdFolders = [];

        Http::fake(function (HttpClientRequest $req) use (&$createdFolders) {
            if ($req->url() === 'https://oauth2.googleapis.com/token') {
                return Http::response([
                    'access_token' => 'ya29.raw-token',
                    'expires_in' => 3600,
                ], 200);
            }

            if ($req->method() === 'GET' && str_contains($req->url(), 'www.googleapis.com/drive/v3/files')) {
                $q = (string) ($req->data()['q'] ?? '');
                foreach ($createdFolders as $key => $folder) {
                    if (str_contains($q, "'{$folder['parent']}' in parents") && str_contains($q, "name = '{$folder['name']}'")) {
                        return Http::response([
                            'files' => [[
                                'id' => $folder['id'],
                                'name' => $folder['name'],
                                'webViewLink' => "https://drive.google.com/drive/folders/{$folder['id']}",
                            ]],
                        ], 200);
                    }
                }

                return Http::response(['files' => []], 200);
            }

            if ($req->method() === 'POST' && str_contains($req->url(), 'www.googleapis.com/drive/v3/files')) {
                $name = (string) ($req->data()['name'] ?? 'Folder');
                $parent = (string) ($req->data()['parents'][0] ?? '');
                $id = match ($name) {
                    'Room 2' => 'folder-room-2',
                    '02-12-2026' => 'folder-date-02122026',
                    'Tari Wulandari - BK-RAW001' => 'folder-client-tari',
                    'Budi Pratama - BK-RAW002' => 'folder-client-budi',
                    default => 'folder-' . count($createdFolders),
                };
                $createdFolders[] = ['id' => $id, 'name' => $name, 'parent' => $parent];

                return Http::response([
                    'id' => $id,
                    'webViewLink' => "https://drive.google.com/drive/folders/{$id}",
                ], 200);
            }

            return Http::response([], 404);
        });

        // Verifikasi booking #1 -> buat Room 2 -> 02-12-2026 -> Tari Wulandari - BK-RAW001
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.payment.verify', $payment1->id_payment), ['action' => 'approve'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $booking1->refresh();
        $this->assertSame(BookingStatus::CONFIRMED, $booking1->status_booking);
        $this->assertSame('folder-client-tari', $booking1->raw_drive_folder_id);

        // Verifikasi booking #2 di room & tanggal sama -> reuse Room 2 & 02-12-2026, hanya buat folder Budi
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.payment.verify', $payment2->id_payment), ['action' => 'approve'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $booking2->refresh();
        $this->assertSame(BookingStatus::CONFIRMED, $booking2->status_booking);
        $this->assertSame('folder-client-budi', $booking2->raw_drive_folder_id);

        $this->assertCount(4, $createdFolders);
        $this->assertSame('RAW_ROOT_99', $createdFolders[0]['parent']);
        $this->assertSame('folder-room-2', $createdFolders[1]['parent']);
        $this->assertSame('folder-date-02122026', $createdFolders[2]['parent']);
        $this->assertSame('folder-date-02122026', $createdFolders[3]['parent']);

        // Pastikan TIDAK PERNAH membuka izin publik ('anyone') pada level folder raw mana pun
        Http::assertNotSent(fn (HttpClientRequest $req) => str_contains($req->url(), '/permissions'));

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.booking.show', $booking1->id_booking))
            ->assertOk()
            ->assertSee('Room 2 / 02-12-2026 / Tari Wulandari - BK-RAW001');
    }

    public function test_qr_gallery_shows_signed_raw_thumbnails_blocks_unsigned_or_foreign_files_and_supports_admin_download(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 10, 12, 0));

        try {
            config([
                'services.google_drive.client_id' => 'client-id-123',
                'services.google_drive.client_secret' => 'client-secret-xyz',
                'services.google_drive.refresh_token' => '1//refresh-xyz',
            ]);

            $room = Room::create([
                'nama_room' => 'Room 2',
                'cabang' => CabangStudio::BATU_LIMA->value,
                'jenis_room' => JenisRoom::PHOTO_STUDIO->value,
                'kapasitas' => 8,
                'harga_per_orang' => 30000,
                'durasi_menit' => 8,
                'jeda_booking_menit' => 30,
                'status' => RoomStatus::AKTIF->value,
            ]);

            $booking = Booking::create([
                'kode_booking' => 'BK-GALLERY1',
                'nama_pelanggan' => 'Nadia Karim',
                'no_hp_pelanggan' => '6281288887777',
                'tanggal_booking' => now()->toDateString(),
                'status_booking' => BookingStatus::CONFIRMED->value,
                'total_harga' => 60000,
                'raw_drive_folder_id' => 'raw-folder-nadia',
            ]);

            BookingDetail::create([
                'id_booking' => $booking->id_booking,
                'id_room' => $room->id_room,
                'tanggal_sesi' => now()->toDateString(),
                'jam_mulai' => '10:00',
                'jam_selesai' => '10:08',
                'jam_blok_selesai' => '10:30',
                'jumlah_orang' => 2,
                'harga_satuan' => 30000,
                'harga' => 60000,
            ]);

            Http::fake([
                'https://oauth2.googleapis.com/token' => Http::response([
                    'access_token' => 'ya29.gallery-token',
                    'expires_in' => 3600,
                ], 200),
                'https://www.googleapis.com/drive/v3/files?*' => Http::response([
                    'files' => [
                        [
                            'id' => 'file-raw-2',
                            'name' => 'IMG_002.jpg',
                            'mimeType' => 'image/jpeg',
                            'thumbnailLink' => 'https://lh3.googleusercontent.com/thumb2=s220',
                        ],
                        [
                            'id' => 'file-raw-1',
                            'name' => 'IMG_001.jpg',
                            'mimeType' => 'image/jpeg',
                            'thumbnailLink' => 'https://lh3.googleusercontent.com/thumb1=s220',
                        ],
                    ],
                ], 200),
                'https://lh3.googleusercontent.com/thumb1=s480' => Http::response('fake-jpeg-thumb-bytes', 200, [
                    'Content-Type' => 'image/jpeg',
                ]),
                'https://www.googleapis.com/drive/v3/files/file-raw-1?*' => Http::response('full-original-image-bytes', 200, [
                    'Content-Type' => 'image/jpeg',
                ]),
            ]);

            // 1. Halaman QR menampilkan galeri foto khusus sesi aktif Nadia
            $this->get(route('edit-foto.form', $room->id_room))
                ->assertOk()
                ->assertSee('Galeri Foto Sesi Anda')
                ->assertSee('raw-photo-search')
                ->assertSeeInOrder(['IMG_001.jpg', 'IMG_002.jpg'])
                ->assertSee('2 foto');

            // 2. Endpoint proxy menolak URL tanpa tanda tangan (unsigned)
            $this->get("/edit-foto/raw-thumb/{$booking->id_booking}/file-raw-1")
                ->assertStatus(403);

            // 3. Endpoint proxy menolak file milik folder lain/asing (walau signed)
            $foreignSignedUrl = URL::temporarySignedRoute('edit-foto.raw-thumb', now()->addMinutes(30), [
                'booking' => $booking->id_booking,
                'fileId' => 'file-foreign-999',
            ]);
            $this->get($foreignSignedUrl)->assertStatus(404);

            // 4. Signed URL valid berhasil men-stream thumbnail
            $validSignedUrl = URL::temporarySignedRoute('edit-foto.raw-thumb', now()->addMinutes(30), [
                'booking' => $booking->id_booking,
                'fileId' => 'file-raw-1',
            ]);
            $thumbRes = $this->get($validSignedUrl);
            $thumbRes->assertOk();
            $this->assertSame('fake-jpeg-thumb-bytes', $thumbRes->getContent());

            // 5. Endpoint muat ulang JSON mengembalikan foto terurut natural
            $this->getJson(route('edit-foto.raw-photos', $room->id_room))
                ->assertOk()
                ->assertJson([
                    'success' => true,
                    'has_session' => true,
                    'has_raw_folder' => true,
                ])
                ->assertJsonPath('photos.0.name', 'IMG_001.jpg')
                ->assertJsonPath('photos.1.name', 'IMG_002.jpg');

            // 6. Pelanggan mengirim request dengan foto pilihan -> menyimpan drive_file_id dan mereset QR berikutnya
            $this->post(route('edit-foto.store', $room->id_room), [
                'nama_pelanggan' => 'Nadia Karim',
                'nomor_wa' => '081288887777',
                'nomor_wa_confirmation' => '081288887777',
                'jenis_layanan' => 'foto_frame',
                'items' => [
                    [
                        'nama_file' => 'IMG_001.jpg',
                        'drive_file_id' => 'file-raw-1',
                        'instruksi_edit' => 'Natural',
                    ],
                ],
                'persetujuan_data' => '1',
                'website' => '',
            ])->assertRedirect();

            $editRequest = PhotoEditRequest::where('id_booking', $booking->id_booking)->firstOrFail();
            $item = EditRequestItem::where('id_request', $editRequest->id_request)->firstOrFail();
            $this->assertSame('file-raw-1', $item->drive_file_id);

            // Scan QR berikutnya tidak lagi menampilkan galeri ataupun data Nadia
            $this->get(route('edit-foto.form', $room->id_room))
                ->assertOk()
                ->assertDontSee('Galeri Foto Sesi Anda')
                ->assertDontSee('IMG_001.jpg')
                ->assertDontSee('Nadia Karim');

            // Admin Editor dapat melihat tombol unduh asli & mengunduh foto mentah
            $this->actingAs($this->admin, 'admin')
                ->get(route('admin.edit-foto.show', $editRequest->id_request))
                ->assertOk()
                ->assertSee('Unduh Asli')
                ->assertSee('IMG_001.jpg');

            $downloadRes = $this->actingAs($this->admin, 'admin')
                ->get(route('admin.edit-foto.item.download', [$editRequest->id_request, $item->id_item]));
            $downloadRes->assertOk();
            $this->assertSame('full-original-image-bytes', $downloadRes->getContent());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_thumbnail_cache_stores_binary_jpeg_safely_in_utf8_database_cache(): void
    {
        config([
            'services.google_drive.client_id' => 'client-id-123',
            'services.google_drive.client_secret' => 'client-secret-xyz',
            'services.google_drive.refresh_token' => '1//refresh-xyz',
        ]);

        // Simulasi byte JPEG mentah yang memiliki byte non-UTF-8 (\xFF\xD8\xFF\xE0)
        $binaryJpeg = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9";

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.bin-token',
                'expires_in' => 3600,
            ], 200),
            'https://www.googleapis.com/drive/v3/files?*' => Http::response([
                'files' => [[
                    'id' => 'file-bin-001',
                    'name' => 'RAW_BINARY.jpg',
                    'mimeType' => 'image/jpeg',
                    'thumbnailLink' => 'https://lh3.googleusercontent.com/bin001=s220',
                ]],
            ], 200),
            'https://lh3.googleusercontent.com/bin001=s480' => Http::response($binaryJpeg, 200, [
                'Content-Type' => 'image/jpeg',
            ]),
        ]);

        $drive = app(DriveStorage::class);
        $first = $drive->fetchImageThumbnail('file-bin-001', 'folder-bin-99');

        $this->assertNotNull($first);
        $this->assertSame($binaryJpeg, $first['body']);

        // Pastikan payload cache murni ASCII/UTF-8 base64 (aman untuk MySQL utf8mb4 cache table)
        $cachedPayload = Cache::get('gdrive_thumb_file-bin-001');
        $this->assertIsArray($cachedPayload);
        $this->assertArrayHasKey('body_b64', $cachedPayload);
        $this->assertTrue(mb_check_encoding((string) $cachedPayload['body_b64'], 'UTF-8'));
        $this->assertSame(base64_encode($binaryJpeg), $cachedPayload['body_b64']);

        // Pemanggilan kedua mengambil dari cache tanpa gagal decode
        $second = $drive->fetchImageThumbnail('file-bin-001', 'folder-bin-99');
        $this->assertSame($binaryJpeg, $second['body']);
    }

    public function test_claim_edit_request_immediately_creates_google_drive_subfolder(): void
    {
        config([
            'services.google_drive.client_id' => 'client-id-123',
            'services.google_drive.client_secret' => 'client-secret-xyz',
            'services.google_drive.refresh_token' => '1//refresh-xyz',
            'services.google_drive.folder_id' => 'edited-parent-01',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.claim-token',
                'expires_in' => 3600,
            ], 200),
            'https://www.googleapis.com/drive/v3/files?*' => Http::response([
                'id' => 'drive-claim-folder-01',
                'webViewLink' => 'https://drive.google.com/drive/folders/drive-claim-folder-01',
            ], 200),
            'https://www.googleapis.com/drive/v3/files/drive-claim-folder-01/permissions?*' => Http::response([
                'id' => 'anyoneWithLink',
                'role' => 'reader',
                'type' => 'anyone',
            ], 200),
        ]);

        $editRequest = $this->createProcessingEditRequest('ED-CLM0001');
        $editRequest->update([
            'nama_pelanggan' => 'Rina Putri',
            'handled_by' => null,
            'status_edit' => EditStatus::MENUNGGU_VERIFIKASI->value,
        ]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.accept', $editRequest->id_request))
            ->assertSessionHas('success');

        $this->assertNull($editRequest->fresh()->drive_folder_id);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.claim', $editRequest->id_request))
            ->assertSessionHas('success');

        $editRequest->refresh();
        $this->assertSame(EditStatus::DIPROSES, $editRequest->status_edit);
        $this->assertSame('drive-claim-folder-01', $editRequest->drive_folder_id);
        $this->assertSame('https://drive.google.com/drive/folders/drive-claim-folder-01', $editRequest->drive_folder_url);

        Http::assertSent(function (HttpClientRequest $req) {
            return $req->method() === 'POST'
                && str_contains($req->url(), 'www.googleapis.com/drive/v3/files')
                && ($req->data()['name'] ?? null) === 'ED-CLM0001 - Rina Putri'
                && ($req->data()['parents'] ?? null) === ['edited-parent-01'];
        });
    }

    public function test_claim_edit_request_still_succeeds_if_drive_folder_creation_fails_transiently(): void
    {
        config([
            'services.google_drive.client_id' => 'client-id-123',
            'services.google_drive.client_secret' => 'client-secret-xyz',
            'services.google_drive.refresh_token' => '1//refresh-xyz',
            'services.google_drive.folder_id' => 'edited-parent-01',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.claim-fail-token',
                'expires_in' => 3600,
            ], 200),
            'https://www.googleapis.com/drive/v3/files?*' => Http::response([
                'error' => ['message' => 'Temporary Drive outage'],
            ], 500),
        ]);

        $editRequest = $this->createProcessingEditRequest('ED-CLMFAIL');
        $editRequest->update([
            'handled_by' => null,
            'status_edit' => EditStatus::PENDING->value,
        ]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.claim', $editRequest->id_request))
            ->assertSessionHas('success');

        $editRequest->refresh();
        $this->assertSame(EditStatus::DIPROSES, $editRequest->status_edit);
        $this->assertNull($editRequest->drive_folder_id);
    }

    public function test_stalled_database_queue_uploads_automatically_during_admin_status_polling(): void
    {
        config([
            'queue.default' => 'database',
            'services.google_drive.client_id' => 'client-id-123',
            'services.google_drive.client_secret' => 'client-secret-xyz',
            'services.google_drive.refresh_token' => '1//refresh-xyz',
            'services.google_drive.folder_id' => 'edited-parent-02',
        ]);

        Storage::fake('private');

        $editRequest = $this->createProcessingEditRequest('ED-STALL01');
        $photoFile = UploadedFile::fake()->image('stalled_edit.jpg', 600, 800);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.upload', $editRequest->id_request), [
                'photos' => [$photoFile],
                'kategori_hasil' => 'foto_frame',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(1, DB::table('jobs')->count());

        $photo = EditedPhoto::where('id_request', $editRequest->id_request)->firstOrFail();
        $tempPath = substr((string) $photo->drive_url, 5);
        Storage::disk('private')->assertExists($tempPath);

        // Sebelum grace period (4 detik), polling membiarkan antrean agar queue:work aktif diprioritaskan
        $this->actingAs($this->admin, 'admin')
            ->getJson(route('admin.edit-foto.status', $editRequest->id_request))
            ->assertOk()
            ->assertJson(['has_pending' => true]);

        $this->assertSame(1, DB::table('jobs')->count());

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.stalled-token',
                'expires_in' => 3600,
            ], 200),
            'https://www.googleapis.com/drive/v3/files?*' => Http::response([
                'id' => 'drive-stalled-folder-99',
                'webViewLink' => 'https://drive.google.com/drive/folders/drive-stalled-folder-99',
            ], 200),
            'https://www.googleapis.com/drive/v3/files/drive-stalled-folder-99/permissions?*' => Http::response([
                'id' => 'anyoneWithLink',
                'role' => 'reader',
                'type' => 'anyone',
            ], 200),
            'https://www.googleapis.com/upload/drive/v3/files?*' => Http::response([
                'id' => 'drive-stalled-file-77',
                'webViewLink' => 'https://drive.google.com/file/d/drive-stalled-file-77/view',
            ], 200),
            'https://www.googleapis.com/drive/v3/files/drive-stalled-file-77?*' => Http::response('', 204),
        ]);

        // Setelah melewati grace period tanpa queue:work, polling status otomatis memproses unggahan ke Drive
        Carbon::setTestNow(now()->addSeconds(6));
        try {
            $this->actingAs($this->admin, 'admin')
                ->getJson(route('admin.edit-foto.status', $editRequest->id_request))
                ->assertOk()
                ->assertJson([
                    'has_pending' => false,
                    'drive_folder_url' => 'https://drive.google.com/drive/folders/drive-stalled-folder-99',
                ])
                ->assertJsonPath('photos.0.state', 'drive');
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame(0, DB::table('jobs')->count());
        Storage::disk('private')->assertMissing($tempPath);

        $photo->refresh();
        $this->assertSame('drive-stalled-file-77', $photo->drive_file_id);
        $this->assertSame('https://drive.google.com/file/d/drive-stalled-file-77/view', $photo->drive_url);
    }

    private function createProcessingEditRequest(string $code = 'ED-DRV12345'): PhotoEditRequest
    {
        $room = Room::create([
            'nama_room' => 'Room 2 Batu Lima',
            'cabang' => CabangStudio::BATU_LIMA->value,
            'jenis_room' => JenisRoom::PHOTO_STUDIO->value,
            'deskripsi' => 'Studio self-photo',
            'kapasitas' => 4,
            'status' => RoomStatus::AKTIF->value,
        ]);

        return PhotoEditRequest::create([
            'kode_request' => $code,
            'id_room' => $room->id_room,
            'sumber' => RequestSource::ADMIN->value,
            'created_by' => $this->admin->id_admin,
            'handled_by' => $this->admin->id_admin,
            'nama_pelanggan' => 'Sinta Dewi',
            'nomor_wa' => '6281234567890',
            'persetujuan_data' => true,
            'persetujuan_at' => now(),
            'status_edit' => EditStatus::DIPROSES->value,
        ]);
    }
}
