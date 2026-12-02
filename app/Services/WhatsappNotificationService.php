<?php

namespace App\Services;

use App\Contracts\WhatsappGateway;
use App\Models\Booking;
use App\Models\Setting;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class WhatsappNotificationService
{
    /**
     * Definisi tunggal template pesan WhatsApp beserta nilai bawaan dan placeholder.
     */
    public const TEMPLATE_DEFINITIONS = [
        'wa_template_booking_pending' => [
            'label' => 'Booking Menunggu Verifikasi Pembayaran',
            'default' => 'Halo {nama}, booking Anda ({kode_booking}) sebesar Rp {total_harga} sedang menunggu verifikasi pembayaran.',
            'deskripsi' => 'Template WA saat bukti bayar diupload',
            'placeholders' => ['{nama}', '{kode_booking}', '{total_harga}'],
        ],
        'wa_template_booking_confirmed' => [
            'label' => 'Booking Dikonfirmasi',
            'default' => 'Halo {nama}, pembayaran booking Anda ({kode_booking}) telah dikonfirmasi. Selamat menikmati sesi foto!',
            'deskripsi' => 'Template WA saat booking dikonfirmasi',
            'placeholders' => ['{nama}', '{kode_booking}'],
        ],
        'wa_template_booking_rejected' => [
            'label' => 'Bukti Pembayaran Ditolak',
            'default' => 'Halo {nama}, bukti pembayaran booking Anda ({kode_booking}) ditolak. Silakan upload ulang bukti pembayaran.',
            'deskripsi' => 'Template WA saat bukti bayar ditolak',
            'placeholders' => ['{nama}', '{kode_booking}'],
        ],
        'wa_template_edit_delivery' => [
            'label' => 'Pengiriman Hasil Edit Foto & Frame',
            'default' => 'Halo {nama}, hasil edit foto & frame Anda ({kode_request}) sudah selesai. Silakan cek & unduh di: {link_drive}',
            'deskripsi' => 'Template WA saat pengiriman hasil edit foto',
            'placeholders' => ['{nama}', '{kode_request}', '{link_drive}'],
        ],
    ];

    public function __construct(
        private ?WhatsappGateway $gateway = null,
    ) {}

    private function whatsapp(): WhatsappGateway
    {
        return $this->gateway ??= app(WhatsappGateway::class);
    }

    public function renderTemplate(string $key, array $variables): string
    {
        $default = self::TEMPLATE_DEFINITIONS[$key]['default'] ?? '';
        $template = $default;

        try {
            if (Schema::hasTable('settings')) {
                $template = (string) Setting::getValue($key, $default);
            }
        } catch (Throwable) {
            $template = $default;
        }

        return strtr($template, $variables);
    }

    public function sendBookingPending(Booking $booking): array
    {
        return $this->dispatchSafely($booking->no_hp_pelanggan, 'wa_template_booking_pending', [
            '{nama}' => $booking->nama_pelanggan,
            '{kode_booking}' => $booking->kode_booking,
            '{total_harga}' => number_format((float) $booking->total_harga, 0, ',', '.'),
        ], ['kode_booking' => $booking->kode_booking, 'event' => 'booking_pending']);
    }

    public function sendBookingConfirmed(Booking $booking): array
    {
        return $this->dispatchSafely($booking->no_hp_pelanggan, 'wa_template_booking_confirmed', [
            '{nama}' => $booking->nama_pelanggan,
            '{kode_booking}' => $booking->kode_booking,
        ], ['kode_booking' => $booking->kode_booking, 'event' => 'booking_confirmed']);
    }

    public function sendBookingRejected(Booking $booking): array
    {
        return $this->dispatchSafely($booking->no_hp_pelanggan, 'wa_template_booking_rejected', [
            '{nama}' => $booking->nama_pelanggan,
            '{kode_booking}' => $booking->kode_booking,
        ], ['kode_booking' => $booking->kode_booking, 'event' => 'booking_rejected']);
    }

    private function dispatchSafely(?string $phone, string $templateKey, array $variables, array $context = []): array
    {
        if (! $phone || ! $this->whatsapp()->isConfigured()) {
            return ['sent' => false, 'skipped' => true];
        }

        try {
            $message = $this->renderTemplate($templateKey, $variables);
            $result = $this->whatsapp()->sendText($phone, $message);

            if (! $result['success']) {
                Log::warning('Notifikasi WAHA otomatis gagal dikirim.', $context + [
                    'error' => $result['error'] ?? null,
                ]);
            }

            return [
                'sent' => $result['success'],
                'skipped' => false,
                'result' => $result,
            ];
        } catch (Throwable $e) {
            Log::warning('Exception saat mengirim notifikasi WAHA otomatis.', $context + [
                'error' => $e->getMessage(),
            ]);

            return ['sent' => false, 'skipped' => false, 'error' => $e->getMessage()];
        }
    }
}
