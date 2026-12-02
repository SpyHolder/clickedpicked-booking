<?php

namespace App\Contracts;

interface WhatsappGateway
{
    /**
     * Periksa apakah konfigurasi gateway WAHA pada .env siap digunakan.
     */
    public function isConfigured(): bool;

    /**
     * Nama session WAHA aktif (dari WHATSAPP_SESSION di .env).
     */
    public function getSessionName(): string;

    /**
     * Cek status koneksi session pada server WAHA.
     *
     * @return array{ok: bool, status: string, session: string, phone: ?string, name: ?string, error: ?string, http_status: ?int}
     */
    public function getSessionStatus(?string $session = null): array;

    /**
     * Kirim pesan teks ke nomor WhatsApp melalui WAHA.
     *
     * @return array{success: bool, external_message_id: ?string, response_body: ?string, error: ?string, http_status: ?int}
     */
    public function sendText(string $phone, string $message, ?string $session = null): array;
}
