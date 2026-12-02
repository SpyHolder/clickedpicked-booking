<?php

namespace App\Services;

use App\Contracts\DriveStorage;
use App\Models\Booking;
use App\Models\PhotoEditRequest;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class GoogleDriveStorage implements DriveStorage
{
    private const DRIVE_API_BASE = 'https://www.googleapis.com/drive/v3';
    private const DRIVE_UPLOAD_BASE = 'https://www.googleapis.com/upload/drive/v3';
    private const OAUTH_TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const CACHE_KEY = 'google_drive_access_token';

    /**
     * Periksa apakah OAuth2 (Refresh Token) atau Service Account sudah dikonfigurasi.
     */
    public function isConfigured(): bool
    {
        return $this->hasOAuthCredentials() || $this->hasServiceAccountCredentials();
    }

    /**
     * Dapatkan status koneksi Google Drive untuk ditampilkan di halaman Pengaturan.
     *
     * @return array{configured: bool, mode: string, email: ?string, has_client_config: bool}
     */
    public function getConnectionStatus(): array
    {
        $hasClientConfig = !empty($this->config('client_id')) && !empty($this->config('client_secret'));
        $connectedEmail = Setting::getValue('google_drive_account_email');

        if ($this->hasOAuthCredentials()) {
            return [
                'configured' => true,
                'mode' => 'oauth',
                'email' => $connectedEmail ?: null,
                'has_client_config' => $hasClientConfig,
            ];
        }

        if ($this->hasServiceAccountCredentials()) {
            return [
                'configured' => true,
                'mode' => 'service_account',
                'email' => (string) $this->config('client_email'),
                'has_client_config' => $hasClientConfig,
            ];
        }

        return [
            'configured' => false,
            'mode' => 'none',
            'email' => null,
            'has_client_config' => $hasClientConfig,
        ];
    }

    /**
     * Buat URL otorisasi OAuth 2.0 untuk menghubungkan akun Google Studio.
     */
    public function buildAuthorizationUrl(string $redirectUri, string $state): string
    {
        $clientId = (string) $this->config('client_id');
        if ($clientId === '') {
            throw new RuntimeException('GOOGLE_DRIVE_CLIENT_ID belum diisi di file .env.');
        }

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/drive',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . $query;
    }

    /**
     * Tukarkan authorization code menjadi Refresh Token lalu simpan terenkripsi di tabel settings.
     *
     * @return array{email: ?string}
     */
    public function exchangeCodeAndStoreToken(string $code, string $redirectUri): array
    {
        $response = Http::asForm()
            ->timeout(20)
            ->post(self::OAUTH_TOKEN_URL, [
                'code' => $code,
                'client_id' => $this->config('client_id'),
                'client_secret' => $this->config('client_secret'),
                'redirect_uri' => $redirectUri,
                'grant_type' => 'authorization_code',
            ]);

        if (!$response->successful()) {
            $err = $response->json('error_description') ?: $response->json('error') ?: $response->body();
            throw new RuntimeException('Gagal menukar kode OAuth Google: ' . $err);
        }

        $payload = $response->json();
        $accessToken = (string) ($payload['access_token'] ?? '');
        $refreshToken = (string) ($payload['refresh_token'] ?? '');

        if ($refreshToken === '') {
            throw new RuntimeException('Google tidak mengembalikan refresh_token. Pastikan consent prompt disetujui.');
        }

        Setting::setValue(
            'google_drive_refresh_token',
            Crypt::encryptString($refreshToken),
            'text',
            'Refresh token OAuth2 Google Drive terenkripsi'
        );

        $ttl = max(60, ((int) ($payload['expires_in'] ?? 3600)) - 120);
        if ($accessToken !== '') {
            Cache::put(self::CACHE_KEY, $accessToken, $ttl);
        } else {
            Cache::forget(self::CACHE_KEY);
        }

        $email = $this->fetchAccountEmail($accessToken ?: $this->getAccessToken());
        if ($email) {
            Setting::setValue('google_drive_account_email', $email, 'text', 'Email akun Google Drive terhubung');
        }

        return ['email' => $email];
    }

    /**
     * Putuskan koneksi OAuth2 Google Drive yang tersimpan di settings.
     */
    public function disconnectOAuth(): void
    {
        Setting::whereIn('key', ['google_drive_refresh_token', 'google_drive_account_email'])->delete();
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Buat atau gunakan kembali folder khusus request di Google Drive.
     *
     * @return array{folder_id: string, folder_url: string}
     */
    public function ensureRequestFolder(PhotoEditRequest $editRequest): array
    {
        return Cache::lock("gdrive-folder-{$editRequest->id_request}", 15)->block(15, function () use ($editRequest) {
            $fresh = $editRequest->fresh() ?? $editRequest;

            if ($this->hasRealDriveFolder($fresh)) {
                return [
                    'folder_id' => (string) $fresh->drive_folder_id,
                    'folder_url' => (string) $fresh->drive_folder_url,
                ];
            }

            $folderName = trim("{$fresh->kode_request} - {$fresh->nama_pelanggan}");
            $parentId = $this->getEditedFolderId();
            $created = $this->createDriveFolder($folderName, $parentId, true);

            $fresh->update([
                'drive_folder_id' => $created['folder_id'],
                'drive_folder_url' => $created['folder_url'],
            ]);

            return $created;
        });
    }

    /**
     * Ambil ID folder induk untuk hasil edit foto (dapat diatur dari Pengaturan atau .env).
     */
    public function getEditedFolderId(): string
    {
        return $this->resolveFolderSetting('google_drive_folder_id', 'folder_id');
    }

    /**
     * Ambil ID folder induk private untuk foto mentah studio.
     */
    public function getRawFolderId(): string
    {
        return $this->resolveFolderSetting('google_drive_raw_folder_id', 'raw_folder_id');
    }

    private function resolveFolderSetting(string $settingKey, string $configKey): string
    {
        return trim((string) (Setting::getValue($settingKey) ?: $this->config($configKey)));
    }

    /**
     * Buat atau ambil folder PRIVATE bertingkat untuk foto mentah client:
     * Folder Raw Induk -> {Nama Room} -> {DD-MM-YYYY} -> {Nama Client} - {Kode Booking}.
     *
     * @return array{folder_id: string, folder_url: string}
     */
    public function ensureBookingRawFolder(Booking $booking): array
    {
        return Cache::lock("gdrive-raw-folder-{$booking->id_booking}", 15)->block(15, function () use ($booking) {
            $fresh = Booking::with('details.room')->find($booking->id_booking) ?? $booking;
            $existingId = trim((string) $fresh->raw_drive_folder_id);

            if ($existingId !== '') {
                return [
                    'folder_id' => $existingId,
                    'folder_url' => "https://drive.google.com/drive/folders/{$existingId}",
                ];
            }

            $detail = $fresh->details->first();
            $roomName = $this->sanitizeFolderSegment((string) ($detail?->room?->nama_room ?: 'Umum'));
            $sessionDate = $detail?->tanggal_sesi ?? $fresh->tanggal_booking ?? now();
            $dateFolderName = Carbon::parse($sessionDate)->format('d-m-Y');
            $clientName = $this->sanitizeFolderSegment((string) $fresh->nama_pelanggan);
            $clientFolderName = trim("{$clientName} - {$fresh->kode_booking}");

            $rawRootId = $this->getRawFolderId();
            $roomFolder = $this->findOrCreateDriveFolder($roomName, $rawRootId, false);
            $dateFolder = $this->findOrCreateDriveFolder($dateFolderName, $roomFolder['folder_id'], false);
            $clientFolder = $this->findOrCreateDriveFolder($clientFolderName, $dateFolder['folder_id'], false);

            $fresh->update([
                'raw_drive_folder_id' => $clientFolder['folder_id'],
            ]);

            return $clientFolder;
        });
    }

    /**
     * Ambil daftar gambar dari folder client di Google Drive, diurutkan natural A-Z / angka.
     *
     * @return list<array{id: string, name: string, mime_type: string, thumbnail_link: ?string, created_time: ?string}>
     */
    public function listFolderImages(string $folderId, bool $forceRefresh = false): array
    {
        $safeFolderId = preg_replace('/[^a-zA-Z0-9_-]/', '', $folderId) ?: '';
        if ($safeFolderId === '' || !$this->isConfigured()) {
            return [];
        }

        $cacheKey = "gdrive_folder_images_{$safeFolderId}";
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, now()->addSeconds(60), function () use ($safeFolderId) {
            $token = $this->getAccessToken();
            $items = [];
            $pageToken = null;
            $maxPages = 3;

            for ($page = 0; $page < $maxPages; $page++) {
                $query = [
                    'q' => "'{$safeFolderId}' in parents and mimeType contains 'image/' and trashed = false",
                    'fields' => 'nextPageToken,files(id,name,mimeType,thumbnailLink,createdTime,modifiedTime)',
                    'orderBy' => 'name',
                    'pageSize' => 200,
                    'supportsAllDrives' => 'true',
                    'includeItemsFromAllDrives' => 'true',
                ];
                if ($pageToken) {
                    $query['pageToken'] = $pageToken;
                }

                $response = Http::withToken($token)
                    ->timeout(20)
                    ->get(self::DRIVE_API_BASE . '/files', $query);

                $this->ensureSuccess($response, 'Gagal membaca daftar foto dari folder Google Drive');

                $files = $response->json('files', []);
                if (!is_array($files)) {
                    break;
                }

                foreach ($files as $file) {
                    $id = (string) ($file['id'] ?? '');
                    $name = (string) ($file['name'] ?? '');
                    if ($id === '' || $name === '') {
                        continue;
                    }

                    $items[] = [
                        'id' => $id,
                        'name' => $name,
                        'mime_type' => (string) ($file['mimeType'] ?? 'image/jpeg'),
                        'thumbnail_link' => !empty($file['thumbnailLink']) ? (string) $file['thumbnailLink'] : null,
                        'created_time' => !empty($file['createdTime'])
                            ? (string) $file['createdTime']
                            : (!empty($file['modifiedTime']) ? (string) $file['modifiedTime'] : null),
                    ];
                }

                $pageToken = $response->json('nextPageToken');
                if (empty($pageToken)) {
                    break;
                }
            }

            usort($items, static fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));

            return $items;
        });
    }

    /**
     * Ambil byte thumbnail gambar secara aman hanya jika file ada di folder raw yang diizinkan.
     *
     * @return array{body: string, content_type: string}|null
     */
    public function fetchImageThumbnail(string $fileId, string $expectedFolderId): ?array
    {
        $matchedItem = $this->findImageInFolder($fileId, $expectedFolderId);
        if ($matchedItem === null) {
            return null;
        }

        $safeFileId = $matchedItem['id'];
        $cacheKey = "gdrive_thumb_{$safeFileId}";
        $cached = Cache::get($cacheKey);

        if (is_array($cached) && !empty($cached['body_b64'])) {
            $decoded = base64_decode((string) $cached['body_b64'], true);
            if ($decoded !== false && $decoded !== '') {
                return [
                    'body' => $decoded,
                    'content_type' => (string) ($cached['content_type'] ?? 'image/jpeg'),
                ];
            }
        }

        $fetched = $this->fetchThumbnailBytesFromDrive($safeFileId, $matchedItem);
        if ($fetched === null) {
            return null;
        }

        // Encode base64 agar byte biner gambar aman disimpan di driver cache database (MySQL utf8mb4)
        Cache::put($cacheKey, [
            'body_b64' => base64_encode($fetched['body']),
            'content_type' => $fetched['content_type'],
        ], now()->addMinutes(30));

        return $fetched;
    }

    /**
     * @param array{id: string, name: string, mime_type: string, thumbnail_link: ?string} $matchedItem
     * @return array{body: string, content_type: string}|null
     */
    private function fetchThumbnailBytesFromDrive(string $safeFileId, array $matchedItem): ?array
    {
        $token = $this->getAccessToken();
        $thumbLink = $matchedItem['thumbnail_link'] ?? null;

        if ($thumbLink) {
            $sizedUrl = preg_replace('/=s\d+$/', '=s480', $thumbLink) ?: $thumbLink;
            $res = Http::timeout(10)->get($sizedUrl);
            if (!$res->successful()) {
                $res = Http::withToken($token)->timeout(10)->get($sizedUrl);
            }
            if ($res->successful() && $res->body() !== '') {
                return [
                    'body' => $res->body(),
                    'content_type' => $res->header('Content-Type') ?: 'image/jpeg',
                ];
            }
        }

        $mediaRes = Http::withToken($token)
            ->timeout(25)
            ->get(self::DRIVE_API_BASE . "/files/{$safeFileId}?alt=media&supportsAllDrives=true");

        if (!$mediaRes->successful() || $mediaRes->body() === '') {
            return null;
        }

        $resized = $this->shrinkImageForThumbnail($mediaRes->body());
        if ($resized !== null) {
            return ['body' => $resized, 'content_type' => 'image/jpeg'];
        }

        return [
            'body' => $mediaRes->body(),
            'content_type' => $mediaRes->header('Content-Type') ?: ($matchedItem['mime_type'] ?? 'image/jpeg'),
        ];
    }

    /**
     * Unduh file asli dari folder raw untuk kebutuhan editor admin.
     *
     * @return array{body: string, content_type: string, name: string}|null
     */
    public function downloadFolderFile(string $fileId, string $expectedFolderId): ?array
    {
        $matchedItem = $this->findImageInFolder($fileId, $expectedFolderId);
        if ($matchedItem === null) {
            return null;
        }

        $safeFileId = $matchedItem['id'];
        $token = $this->getAccessToken();
        $res = Http::withToken($token)
            ->timeout(60)
            ->get(self::DRIVE_API_BASE . "/files/{$safeFileId}?alt=media&supportsAllDrives=true");

        if (!$res->successful()) {
            return null;
        }

        return [
            'body' => $res->body(),
            'content_type' => $res->header('Content-Type') ?: $matchedItem['mime_type'],
            'name' => $matchedItem['name'],
        ];
    }

    /**
     * Pastikan file gambar berada di dalam folder Google Drive yang diizinkan sebelum proxy/unduh.
     *
     * @return array{id: string, name: string, mime_type: string, thumbnail_link: ?string}|null
     */
    private function findImageInFolder(string $fileId, string $expectedFolderId): ?array
    {
        $safeFileId = preg_replace('/[^a-zA-Z0-9_-]/', '', $fileId) ?: '';
        $safeFolderId = preg_replace('/[^a-zA-Z0-9_-]/', '', $expectedFolderId) ?: '';

        if ($safeFileId === '' || $safeFolderId === '' || !$this->isConfigured()) {
            return null;
        }

        $folderImages = $this->listFolderImages($safeFolderId);
        foreach ($folderImages as $item) {
            if ($item['id'] === $safeFileId) {
                return $item;
            }
        }

        // Jika folder sangat penuh (>= 600 file), verifikasi keanggotaan parent langsung via Drive metadata
        if (count($folderImages) >= 600) {
            $token = $this->getAccessToken();
            $metaRes = Http::withToken($token)
                ->timeout(15)
                ->get(self::DRIVE_API_BASE . "/files/{$safeFileId}", [
                    'fields' => 'id,name,mimeType,thumbnailLink,parents,trashed',
                    'supportsAllDrives' => 'true',
                ]);

            if ($metaRes->successful()) {
                $parents = (array) $metaRes->json('parents', []);
                $mimeType = (string) $metaRes->json('mimeType', '');
                if (in_array($safeFolderId, $parents, true)
                    && empty($metaRes->json('trashed'))
                    && str_starts_with($mimeType, 'image/')
                ) {
                    return [
                        'id' => (string) $metaRes->json('id', $safeFileId),
                        'name' => (string) $metaRes->json('name', $safeFileId),
                        'mime_type' => $mimeType ?: 'image/jpeg',
                        'thumbnail_link' => $metaRes->json('thumbnailLink') ?: null,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Cari subfolder bernama persis sama di dalam parent Drive; buat jika belum ada.
     *
     * @return array{folder_id: string, folder_url: string}
     */
    private function findOrCreateDriveFolder(string $name, string $parentId, bool $publicReadable): array
    {
        $cleanName = $this->sanitizeFolderSegment($name);
        $safeParentId = preg_replace('/[^a-zA-Z0-9_-]/', '', $parentId) ?: '';
        $lockKey = 'gdrive-dir-' . sha1($safeParentId . '|' . mb_strtolower($cleanName));

        return Cache::lock($lockKey, 15)->block(15, function () use ($cleanName, $safeParentId, $publicReadable) {
            $token = $this->getAccessToken();
            $escapedName = str_replace(['\\', "'"], ['\\\\', "\\'"], $cleanName);
            $parentTarget = $safeParentId !== '' ? $safeParentId : 'root';
            $query = "'{$parentTarget}' in parents and name = '{$escapedName}' and mimeType = 'application/vnd.google-apps.folder' and trashed = false";

            $searchRes = Http::withToken($token)
                ->timeout(20)
                ->get(self::DRIVE_API_BASE . '/files', [
                    'q' => $query,
                    'fields' => 'files(id,name,webViewLink)',
                    'pageSize' => 1,
                    'supportsAllDrives' => 'true',
                    'includeItemsFromAllDrives' => 'true',
                ]);

            $this->ensureSuccess($searchRes, 'Gagal memeriksa folder Google Drive');

            $existing = $searchRes->json('files.0');
            if (is_array($existing) && !empty($existing['id'])) {
                $existingId = (string) $existing['id'];

                return [
                    'folder_id' => $existingId,
                    'folder_url' => (string) ($existing['webViewLink'] ?: "https://drive.google.com/drive/folders/{$existingId}"),
                ];
            }

            return $this->createDriveFolder($cleanName, $safeParentId, $publicReadable);
        });
    }

    private function sanitizeFolderSegment(string $name): string
    {
        $cleaned = preg_replace('/[\r\n\t]+/', ' ', trim($name)) ?? '';
        $cleaned = str_replace(['/', '\\'], '-', $cleaned);

        return $cleaned !== '' ? $cleaned : 'Folder';
    }

    /**
     * Buat folder Google Drive baru dengan opsi izin akses publik (reader/anyone) atau tetap private.
     *
     * @return array{folder_id: string, folder_url: string}
     */
    private function createDriveFolder(string $name, string $parentId, bool $publicReadable): array
    {
        $token = $this->getAccessToken();

        $metadata = [
            'name' => $name,
            'mimeType' => 'application/vnd.google-apps.folder',
        ];
        if ($parentId !== '') {
            $metadata['parents'] = [$parentId];
        }

        $response = Http::withToken($token)
            ->timeout(20)
            ->post(self::DRIVE_API_BASE . '/files?fields=id,webViewLink&supportsAllDrives=true', $metadata);

        $this->ensureSuccess($response, 'Gagal membuat folder Google Drive');

        $folderId = (string) $response->json('id');
        $folderUrl = (string) ($response->json('webViewLink') ?: "https://drive.google.com/drive/folders/{$folderId}");

        if ($publicReadable) {
            $permResponse = Http::withToken($token)
                ->timeout(15)
                ->post(self::DRIVE_API_BASE . "/files/{$folderId}/permissions?supportsAllDrives=true", [
                    'role' => 'reader',
                    'type' => 'anyone',
                ]);

            $this->ensureSuccess($permResponse, 'Gagal mengatur izin akses publik folder Google Drive');
        }

        return [
            'folder_id' => $folderId,
            'folder_url' => $folderUrl,
        ];
    }

    private function shrinkImageForThumbnail(string $binary): ?string
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagescale')) {
            return null;
        }

        $img = @imagecreatefromstring($binary);
        if (!$img) {
            return null;
        }

        $width = imagesx($img);
        if ($width > 480) {
            $scaled = imagescale($img, 480);
            imagedestroy($img);
            if (!$scaled) {
                return null;
            }
            $img = $scaled;
        }

        ob_start();
        imagejpeg($img, null, 82);
        $jpegBytes = ob_get_clean();
        imagedestroy($img);

        return is_string($jpegBytes) && $jpegBytes !== '' ? $jpegBytes : null;
    }

    /**
     * Unggah file foto dari disk lokal ke folder Google Drive menggunakan multipart upload.
     *
     * @return array{file_id: string, file_url: string}
     */
    public function uploadFile(string $folderId, string $localDisk, string $localPath, string $fileName, string $mimeType): array
    {
        $disk = Storage::disk($localDisk);
        if (!$disk->exists($localPath)) {
            throw new RuntimeException("File sementara {$localPath} tidak ditemukan di disk {$localDisk}.");
        }

        $token = $this->getAccessToken();
        $fileContent = $disk->get($localPath);
        $boundary = 'cpstudio_' . bin2hex(random_bytes(12));

        $metadataJson = json_encode([
            'name' => $fileName,
            'parents' => [$folderId],
        ], JSON_THROW_ON_ERROR);

        $body = "--{$boundary}\r\n"
            . "Content-Type: application/json; charset=UTF-8\r\n\r\n"
            . $metadataJson . "\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: {$mimeType}\r\n\r\n"
            . $fileContent . "\r\n"
            . "--{$boundary}--";

        $response = Http::withToken($token)
            ->timeout(90)
            ->withBody($body, "multipart/related; boundary={$boundary}")
            ->post(self::DRIVE_UPLOAD_BASE . '/files?uploadType=multipart&fields=id,webViewLink,webContentLink&supportsAllDrives=true');

        $this->ensureSuccess($response, 'Gagal mengunggah file ke Google Drive');

        $fileId = (string) $response->json('id');
        $fileUrl = (string) ($response->json('webViewLink') ?: "https://drive.google.com/file/d/{$fileId}/view");

        return [
            'file_id' => $fileId,
            'file_url' => $fileUrl,
        ];
    }

    /**
     * Hapus file dari Google Drive.
     */
    public function deleteFile(string $fileId): void
    {
        if ($fileId === '' || str_starts_with($fileId, 'local:')) {
            return;
        }

        $token = $this->getAccessToken();
        $response = Http::withToken($token)
            ->timeout(15)
            ->delete(self::DRIVE_API_BASE . "/files/{$fileId}?supportsAllDrives=true");

        if ($response->status() === 404) {
            return;
        }

        $this->ensureSuccess($response, 'Gagal menghapus file dari Google Drive');
    }

    private function hasOAuthCredentials(): bool
    {
        return !empty($this->config('client_id'))
            && !empty($this->config('client_secret'))
            && !empty($this->resolveRefreshToken());
    }

    private function hasServiceAccountCredentials(): bool
    {
        return !empty($this->config('client_email'))
            && !empty($this->config('private_key'));
    }

    private function resolveRefreshToken(): string
    {
        $envToken = trim((string) $this->config('refresh_token'));
        if ($envToken !== '') {
            return $envToken;
        }

        $stored = Setting::getValue('google_drive_refresh_token');
        if (!$stored) {
            return '';
        }

        try {
            return Crypt::decryptString((string) $stored);
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function getAccessToken(): string
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        if ($this->hasOAuthCredentials()) {
            $response = Http::asForm()
                ->timeout(20)
                ->post(self::OAUTH_TOKEN_URL, [
                    'client_id' => $this->config('client_id'),
                    'client_secret' => $this->config('client_secret'),
                    'refresh_token' => $this->resolveRefreshToken(),
                    'grant_type' => 'refresh_token',
                ]);

            if (!$response->successful()) {
                $err = $response->json('error_description') ?: $response->json('error') ?: $response->body();
                throw new RuntimeException('Gagal memperbarui token akses Google Drive: ' . $err);
            }

            $token = (string) $response->json('access_token');
            $ttl = max(60, ((int) $response->json('expires_in', 3600)) - 120);
            Cache::put(self::CACHE_KEY, $token, $ttl);

            return $token;
        }

        if ($this->hasServiceAccountCredentials()) {
            return $this->fetchServiceAccountAccessToken();
        }

        throw new RuntimeException('Kredensial Google Drive belum dikonfigurasi.');
    }

    private function fetchServiceAccountAccessToken(): string
    {
        $now = time();
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claim = $this->base64UrlEncode(json_encode([
            'iss' => $this->config('client_email'),
            'scope' => 'https://www.googleapis.com/auth/drive',
            'aud' => self::OAUTH_TOKEN_URL,
            'exp' => $now + 3600,
            'iat' => $now,
        ], JSON_THROW_ON_ERROR));

        $privateKey = str_replace('\n', "\n", (string) $this->config('private_key'));
        $signature = '';
        $signed = openssl_sign("{$header}.{$claim}", $signature, $privateKey, OPENSSL_ALGO_SHA256);

        if (!$signed) {
            throw new RuntimeException('Gagal menandatangani JWT Service Account Google Drive.');
        }

        $jwt = "{$header}.{$claim}." . $this->base64UrlEncode($signature);

        $response = Http::asForm()
            ->timeout(20)
            ->post(self::OAUTH_TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

        if (!$response->successful()) {
            $err = $response->json('error_description') ?: $response->json('error') ?: $response->body();
            throw new RuntimeException('Gagal autentikasi Service Account Google Drive: ' . $err);
        }

        $token = (string) $response->json('access_token');
        $ttl = max(60, ((int) $response->json('expires_in', 3600)) - 120);
        Cache::put(self::CACHE_KEY, $token, $ttl);

        return $token;
    }

    private function fetchAccountEmail(string $accessToken): ?string
    {
        if ($accessToken === '') {
            return null;
        }

        $response = Http::withToken($accessToken)
            ->timeout(10)
            ->get(self::DRIVE_API_BASE . '/about?fields=user(emailAddress)');

        if (!$response->successful()) {
            return null;
        }

        return $response->json('user.emailAddress') ?: null;
    }

    private function ensureSuccess(Response $response, string $prefixMessage): void
    {
        if ($response->successful()) {
            return;
        }

        if ($response->status() === 401) {
            Cache::forget(self::CACHE_KEY);
        }

        $apiMessage = $response->json('error.message') ?: $response->body();
        throw new RuntimeException("{$prefixMessage}: {$apiMessage}");
    }

    private function hasRealDriveFolder(PhotoEditRequest $editRequest): bool
    {
        $folderId = (string) $editRequest->drive_folder_id;

        return $folderId !== ''
            && !str_starts_with($folderId, 'local-folder:')
            && $folderId !== 'manual-drive-link';
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function config(string $key): mixed
    {
        return config("services.google_drive.{$key}");
    }
}
