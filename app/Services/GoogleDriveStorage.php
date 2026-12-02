<?php

namespace App\Services;

use App\Contracts\DriveStorage;
use App\Models\PhotoEditRequest;
use App\Models\Setting;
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

            $token = $this->getAccessToken();
            $folderName = trim("{$fresh->kode_request} - {$fresh->nama_pelanggan}");
            $parentId = trim((string) $this->config('folder_id'));

            $metadata = [
                'name' => $folderName,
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

            // Atur akses folder: siapa saja dengan link dapat melihat (DECISIONS.md #14)
            $permResponse = Http::withToken($token)
                ->timeout(15)
                ->post(self::DRIVE_API_BASE . "/files/{$folderId}/permissions?supportsAllDrives=true", [
                    'role' => 'reader',
                    'type' => 'anyone',
                ]);

            $this->ensureSuccess($permResponse, 'Gagal mengatur izin akses publik folder Google Drive');

            $fresh->update([
                'drive_folder_id' => $folderId,
                'drive_folder_url' => $folderUrl,
            ]);

            return [
                'folder_id' => $folderId,
                'folder_url' => $folderUrl,
            ];
        });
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
