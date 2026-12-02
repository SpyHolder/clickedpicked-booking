<?php

namespace App\Services;

use App\Contracts\WhatsappGateway;
use App\Utils\PhoneNormalizer;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WahaWhatsappService implements WhatsappGateway
{
    public function isConfigured(): bool
    {
        $provider = strtolower(trim((string) config('services.whatsapp.provider', 'waha')));
        if ($provider !== '' && $provider !== 'waha') {
            return false;
        }

        return $this->getApiUrl() !== '';
    }

    public function getApiUrl(): string
    {
        return rtrim(trim((string) config('services.whatsapp.api_url', '')), '/');
    }

    public function getSessionName(): string
    {
        $clean = trim((string) config('services.whatsapp.session', 'default'));

        return $clean !== '' ? $clean : 'default';
    }

    /**
     * Cek status session pada server WAHA (GET /api/sessions — kompatibel WAHA Core & Plus).
     *
     * @return array{ok: bool, status: string, session: string, phone: ?string, name: ?string, error: ?string, http_status: ?int}
     */
    public function getSessionStatus(?string $session = null): array
    {
        $sessionName = trim((string) ($session ?: $this->getSessionName())) ?: 'default';

        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'status' => 'NOT_CONFIGURED',
                'session' => $sessionName,
                'phone' => null,
                'name' => null,
                'error' => 'WHATSAPP_API_URL belum diatur di .env.',
                'http_status' => null,
            ];
        }

        try {
            $response = $this->client()->get($this->getApiUrl() . '/api/sessions');
            $httpStatus = $response->status();
            $json = $response->json() ?? [];

            if (! $response->successful()) {
                $errorMsg = $httpStatus === 401
                    ? 'Unauthorized (401): WHATSAPP_API_KEY di .env belum diisi atau tidak cocok.'
                    : ($json['message'] ?? $json['error'] ?? ('HTTP ' . $httpStatus));

                return [
                    'ok' => false,
                    'status' => 'ERROR',
                    'session' => $sessionName,
                    'phone' => null,
                    'name' => null,
                    'error' => (string) $errorMsg,
                    'http_status' => $httpStatus,
                ];
            }

            $sessions = is_array($json) && array_is_list($json) ? $json : [];
            $matched = collect($sessions)->firstWhere('name', $sessionName);

            if (! $matched && count($sessions) === 1 && $sessionName === 'default') {
                $matched = $sessions[0];
            }

            if (! is_array($matched)) {
                return [
                    'ok' => false,
                    'status' => 'SESSION_NOT_FOUND',
                    'session' => $sessionName,
                    'phone' => null,
                    'name' => null,
                    'error' => "Session '{$sessionName}' tidak ditemukan di server WAHA.",
                    'http_status' => $httpStatus,
                ];
            }

            $status = strtoupper((string) ($matched['status'] ?? 'UNKNOWN'));
            $meId = (string) ($matched['me']['id'] ?? '');
            $phone = $meId !== '' ? preg_replace('/@.*/', '', $meId) : null;
            $pushName = ! empty($matched['me']['pushName']) ? (string) $matched['me']['pushName'] : null;

            return [
                'ok' => $status === 'WORKING',
                'status' => $status,
                'session' => (string) ($matched['name'] ?? $sessionName),
                'phone' => $phone,
                'name' => $pushName,
                'error' => $status === 'WORKING' ? null : "Status session WAHA: {$status}",
                'http_status' => $httpStatus,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status' => 'UNREACHABLE',
                'session' => $sessionName,
                'phone' => null,
                'name' => null,
                'error' => $e->getMessage(),
                'http_status' => null,
            ];
        }
    }

    /**
     * Kirim pesan teks melalui WAHA (POST /api/sendText).
     *
     * @return array{success: bool, external_message_id: ?string, response_body: ?string, error: ?string, http_status: ?int}
     */
    public function sendText(string $phone, string $message, ?string $session = null): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'external_message_id' => null,
                'response_body' => null,
                'error' => 'Server WAHA belum dikonfigurasi pada .env.',
                'http_status' => null,
            ];
        }

        $normalized = PhoneNormalizer::normalize($phone);
        if (! PhoneNormalizer::isValid($phone) || $normalized === '') {
            return [
                'success' => false,
                'external_message_id' => null,
                'response_body' => null,
                'error' => 'Nomor WhatsApp tujuan tidak valid.',
                'http_status' => null,
            ];
        }

        $sessionName = trim((string) ($session ?: $this->getSessionName())) ?: 'default';
        $cacheKey = 'waha_resolved_session:' . sha1($this->getApiUrl());
        if ($session === null && $sessionName === 'default') {
            $cachedSession = (string) Cache::get($cacheKey, '');
            if ($cachedSession !== '') {
                $sessionName = $cachedSession;
            }
        }

        $payload = [
            'chatId' => "{$normalized}@c.us",
            'text' => trim($message),
            'session' => $sessionName,
        ];

        try {
            $response = $this->client()->post($this->getApiUrl() . '/api/sendText', $payload);

            // Jika session 'default' ditolak (403/404) pada WAHA Core, temukan session aktif & coba sekali lagi
            if (in_array($response->status(), [403, 404], true) && $session === null) {
                Cache::forget($cacheKey);
                $discovered = $this->getSessionStatus('default');
                if ($discovered['ok'] && $discovered['session'] !== '' && $discovered['session'] !== $sessionName) {
                    $sessionName = $discovered['session'];
                    Cache::put($cacheKey, $sessionName, now()->addMinutes(5));
                    $payload['session'] = $sessionName;
                    $response = $this->client()->post($this->getApiUrl() . '/api/sendText', $payload);
                }
            }

            $body = $response->body();
            $json = $response->json() ?? [];
            $httpStatus = $response->status();

            if (! $response->successful()) {
                $err = $httpStatus === 401
                    ? 'Unauthorized (401): periksa WHATSAPP_API_KEY di .env.'
                    : ($json['message'] ?? $json['error'] ?? ('HTTP ' . $httpStatus));

                Log::warning('WAHA sendText gagal.', [
                    'chat_id' => $payload['chatId'],
                    'session' => $sessionName,
                    'status' => $httpStatus,
                    'error' => $err,
                ]);

                return [
                    'success' => false,
                    'external_message_id' => null,
                    'response_body' => substr($body, 0, 2000),
                    'error' => (string) $err,
                    'http_status' => $httpStatus,
                ];
            }

            $externalId = null;
            if (is_array($json['id'] ?? null) && ! empty($json['id']['_serialized'])) {
                $externalId = (string) $json['id']['_serialized'];
            } elseif (is_string($json['id'] ?? null)) {
                $externalId = $json['id'];
            } elseif (is_string($json['key']['id'] ?? null)) {
                $externalId = $json['key']['id'];
            }

            return [
                'success' => true,
                'external_message_id' => $externalId,
                'response_body' => substr($body, 0, 2000),
                'error' => null,
                'http_status' => $httpStatus,
            ];
        } catch (Throwable $e) {
            Log::warning('Koneksi WAHA gagal saat mengirim pesan.', [
                'chat_id' => $payload['chatId'],
                'session' => $sessionName,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'external_message_id' => null,
                'response_body' => null,
                'error' => $e->getMessage(),
                'http_status' => null,
            ];
        }
    }

    private function client(): PendingRequest
    {
        $timeout = max(2, (int) config('services.whatsapp.timeout', 10));
        $req = Http::timeout($timeout)->connectTimeout(5)->acceptJson();

        $apiKey = trim((string) config('services.whatsapp.api_key', ''));
        if ($apiKey !== '') {
            $req = $req->withHeaders(['X-Api-Key' => $apiKey]);
        }

        return $req;
    }
}
