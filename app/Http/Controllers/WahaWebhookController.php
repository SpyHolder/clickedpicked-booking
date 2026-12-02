<?php

namespace App\Http\Controllers;

use App\Enums\DeliveryStatus;
use App\Models\PhotoDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WahaWebhookController extends Controller
{
    /**
     * Tangani webhook status pesan (message.ack) dari server WAHA.
     */
    public function handle(Request $request): JsonResponse
    {
        $expectedSecret = trim((string) config('services.whatsapp.webhook_secret', ''));
        if ($expectedSecret === '') {
            return response()->json(['message' => 'Webhook secret belum diatur.'], 403);
        }

        $provided = trim((string) ($request->header('X-Webhook-Secret') ?: $request->query('secret', '')));
        if ($provided === '' || ! hash_equals($expectedSecret, $provided)) {
            return response()->json(['message' => 'Unauthorized webhook request.'], 403);
        }

        $event = (string) $request->input('event', '');
        if ($event !== 'message.ack') {
            return response()->json(['ok' => true, 'ignored' => $event]);
        }

        $payload = $request->input('payload', []);
        $messageId = is_array($payload) ? trim((string) ($payload['id'] ?? '')) : '';
        $ack = is_array($payload) ? $payload['ack'] ?? null : null;
        $ackName = is_array($payload) ? strtoupper((string) ($payload['ackName'] ?? '')) : '';

        if ($messageId === '') {
            return response()->json(['ok' => true, 'updated' => 0]);
        }

        $delivery = PhotoDelivery::where('external_message_id', $messageId)->first();
        if (! $delivery) {
            return response()->json(['ok' => true, 'updated' => 0]);
        }

        $isRead = $ack === 3 || $ack === 4 || $ackName === 'READ' || $ackName === 'PLAYED';
        $isDelivered = $ack === 2 || $ackName === 'DEVICE';

        if ($isRead) {
            $delivery->update([
                'status_pengiriman' => DeliveryStatus::READ->value,
                'delivered_at' => $delivery->delivered_at ?? now(),
                'read_at' => $delivery->read_at ?? now(),
            ]);
        } elseif ($isDelivered && $delivery->status_pengiriman !== DeliveryStatus::READ) {
            $delivery->update([
                'status_pengiriman' => DeliveryStatus::DELIVERED->value,
                'delivered_at' => $delivery->delivered_at ?? now(),
            ]);
        }

        return response()->json(['ok' => true, 'updated' => 1]);
    }
}
