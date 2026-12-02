<?php

namespace Tests\Feature;

use App\Contracts\WhatsappGateway;
use App\Enums\BookingStatus;
use App\Enums\DeliveryStatus;
use App\Enums\EditStatus;
use App\Enums\PaymentStatus;
use App\Enums\RoomStatus;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PhotoDelivery;
use App\Models\PhotoEditRequest;
use App\Models\Room;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WahaWhatsappTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::create([
            'nama' => 'Admin WAHA',
            'email' => 'waha-admin@clicked.studio',
            'password' => Hash::make('password123'),
            'no_hp' => '6281111111111',
            'is_active' => true,
        ]);
    }

    public function test_waha_gateway_normalizes_phone_to_chat_id_and_sends_api_key_header(): void
    {
        config()->set('services.whatsapp.provider', 'waha');
        config()->set('services.whatsapp.api_url', 'http://150.109.21.214:3000/');
        config()->set('services.whatsapp.api_key', 'secret-key-123');
        config()->set('services.whatsapp.session', 'studio-utama');

        Http::fake([
            '150.109.21.214:3000/api/sendText' => Http::response([
                'id' => ['_serialized' => 'true_6281234567890@c.us_ABC123'],
            ], 201),
        ]);

        $res = app(WhatsappGateway::class)->sendText('0812-3456-7890', 'Halo tes WAHA!');

        $this->assertTrue($res['success']);
        $this->assertSame('true_6281234567890@c.us_ABC123', $res['external_message_id']);

        Http::assertSent(function ($request) {
            return $request->url() === 'http://150.109.21.214:3000/api/sendText'
                && $request->hasHeader('X-Api-Key', 'secret-key-123')
                && $request['chatId'] === '6281234567890@c.us'
                && $request['text'] === 'Halo tes WAHA!'
                && $request['session'] === 'studio-utama';
        });
    }

    public function test_edit_foto_send_wa_dispatches_via_waha_and_logs_failed_fallback(): void
    {
        config()->set('services.whatsapp.provider', 'waha');
        config()->set('services.whatsapp.api_url', 'http://150.109.21.214:3000');
        config()->set('services.whatsapp.api_key', 'secret-key-123');
        config()->set('services.whatsapp.session', 'default');

        $room = Room::create([
            'nama_room' => 'Room 2',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 6,
            'harga_per_orang' => 30000,
            'durasi_menit' => 8,
            'jeda_booking_menit' => 30,
            'status' => RoomStatus::AKTIF->value,
        ]);

        $req = PhotoEditRequest::create([
            'kode_request' => 'ED-WAHA01',
            'id_room' => $room->id_room,
            'jenis_layanan' => 'foto_frame',
            'jumlah_slot' => 2,
            'sumber' => 'qr',
            'nama_pelanggan' => 'Tari Photobooth',
            'nomor_wa' => '6281299998888',
            'persetujuan_data' => true,
            'persetujuan_at' => now(),
            'status_edit' => EditStatus::SELESAI->value,
        ]);

        // 1. Pertama WAHA gagal (401) -> tercatat failed; 2. Retry WAHA berhasil (201) -> tercatat sent
        Http::fake([
            '150.109.21.214:3000/api/sendText' => Http::sequence()
                ->push(['message' => 'Unauthorized'], 401)
                ->push(['id' => 'msg_waha_999'], 201),
        ]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.send-wa', $req->id_request), [
                'pesan' => 'Hasil foto Tari siap!',
            ])
            ->assertSessionHas('error')
            ->assertSessionHas('wa_redirect_url');

        $this->assertEquals(EditStatus::SELESAI, $req->fresh()->status_edit);
        $this->assertDatabaseHas('photo_deliveries', [
            'id_request' => $req->id_request,
            'metode' => 'waha',
            'status_pengiriman' => DeliveryStatus::FAILED->value,
        ]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.edit-foto.send-wa', $req->id_request), [
                'pesan' => 'Hasil foto Tari siap dikirim!',
            ])
            ->assertSessionHas('success')
            ->assertSessionMissing('wa_redirect_url');

        $this->assertEquals(EditStatus::DIKIRIM, $req->fresh()->status_edit);
        $this->assertDatabaseHas('photo_deliveries', [
            'id_request' => $req->id_request,
            'metode' => 'waha',
            'status_pengiriman' => DeliveryStatus::SENT->value,
            'external_message_id' => 'msg_waha_999',
        ]);
    }

    public function test_payment_upload_confirm_and_reject_send_waha_notifications(): void
    {
        Storage::fake('private');

        config()->set('services.whatsapp.provider', 'waha');
        config()->set('services.whatsapp.api_url', 'http://150.109.21.214:3000');
        config()->set('services.whatsapp.api_key', 'secret-key-123');

        Http::fake([
            '150.109.21.214:3000/api/sendText' => Http::response(['id' => 'msg_booking_1'], 201),
        ]);

        $booking = Booking::create([
            'kode_booking' => 'BK-WAHA99',
            'nama_pelanggan' => 'Nadia Studio',
            'no_hp_pelanggan' => '081377776666',
            'tanggal_booking' => now()->toDateString(),
            'status_booking' => BookingStatus::PENDING->value,
            'total_harga' => 120000,
        ]);

        // 1. Pelanggan unggah bukti -> wa_template_booking_pending
        $this->post(route('booking.payment.upload', $booking->kode_booking), [
            'bukti_pembayaran' => UploadedFile::fake()->image('bukti.jpg', 400, 400),
        ])->assertRedirect(route('booking.done', $booking->kode_booking));

        $payment = Payment::where('id_booking', $booking->id_booking)->firstOrFail();

        // 2. Admin tolak bukti -> wa_template_booking_rejected
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.payment.verify', $payment->id_payment), ['action' => 'reject'])
            ->assertRedirect();

        $this->assertEquals(PaymentStatus::FAILED, $payment->fresh()->status_pembayaran);

        // 3. Pelanggan upload ulang -> admin verifikasi -> wa_template_booking_confirmed
        $this->post(route('booking.payment.reupload', $booking->kode_booking), [
            'bukti_pembayaran' => UploadedFile::fake()->image('bukti2.jpg', 400, 400),
        ])->assertRedirect();

        $payment2 = Payment::where('id_booking', $booking->id_booking)->latest('id_payment')->firstOrFail();
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.payment.verify', $payment2->id_payment), ['action' => 'verify'])
            ->assertRedirect();

        $sentTexts = collect(Http::recorded())->map(fn ($pair) => $pair[0]['text'] ?? '');
        $this->assertCount(4, $sentTexts);
        $this->assertTrue($sentTexts->contains(fn ($t) => str_contains($t, 'BK-WAHA99') && str_contains($t, '120.000')));
        $this->assertTrue($sentTexts->contains(fn ($t) => str_contains($t, 'BK-WAHA99') && str_contains($t, 'ditolak')));
        $this->assertTrue($sentTexts->contains(fn ($t) => str_contains($t, 'BK-WAHA99') && str_contains($t, 'dikonfirmasi')));
    }

    public function test_waha_webhook_updates_delivery_ack_status_with_secret_verification(): void
    {
        config()->set('services.whatsapp.webhook_secret', 'waha-hook-secret');

        $room = Room::create([
            'nama_room' => 'Room 3',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 6,
            'harga_per_orang' => 30000,
            'durasi_menit' => 8,
            'jeda_booking_menit' => 30,
            'status' => RoomStatus::AKTIF->value,
        ]);

        $req = PhotoEditRequest::create([
            'kode_request' => 'ED-HOOK01',
            'id_room' => $room->id_room,
            'jenis_layanan' => 'foto_frame',
            'jumlah_slot' => 2,
            'sumber' => 'qr',
            'nama_pelanggan' => 'Raka',
            'nomor_wa' => '6281211112222',
            'persetujuan_data' => true,
            'persetujuan_at' => now(),
            'status_edit' => EditStatus::DIKIRIM->value,
        ]);

        $delivery = PhotoDelivery::create([
            'id_request' => $req->id_request,
            'id_admin' => $this->admin->id_admin,
            'metode' => 'waha',
            'recipient_phone' => '6281211112222',
            'pesan' => 'Tes',
            'status_pengiriman' => DeliveryStatus::SENT->value,
            'external_message_id' => 'waha_msg_ack_1',
            'sent_at' => now(),
        ]);

        // Secret salah -> 403
        $this->postJson(route('webhooks.waha'), ['event' => 'message.ack'])
            ->assertStatus(403);

        // ACK 2 -> delivered
        $this->withHeaders(['X-Webhook-Secret' => 'waha-hook-secret'])
            ->postJson(route('webhooks.waha'), [
                'event' => 'message.ack',
                'payload' => ['id' => 'waha_msg_ack_1', 'ack' => 2],
            ])
            ->assertOk();

        $delivery->refresh();
        $this->assertEquals(DeliveryStatus::DELIVERED, $delivery->status_pengiriman);
        $this->assertNotNull($delivery->delivered_at);

        // ACK 3 -> read
        $this->withHeaders(['X-Webhook-Secret' => 'waha-hook-secret'])
            ->postJson(route('webhooks.waha'), [
                'event' => 'message.ack',
                'payload' => ['id' => 'waha_msg_ack_1', 'ack' => 3],
            ])
            ->assertOk();

        $delivery->refresh();
        $this->assertEquals(DeliveryStatus::READ, $delivery->status_pengiriman);
        $this->assertNotNull($delivery->read_at);
    }

    public function test_waha_service_checks_session_status_from_env_config_and_handles_waha_core(): void
    {
        config()->set('services.whatsapp.provider', 'waha');
        config()->set('services.whatsapp.api_url', 'http://150.109.21.214:3000');
        config()->set('services.whatsapp.api_key', 'env-secret-key');
        config()->set('services.whatsapp.session', 'default');

        Http::fake([
            '150.109.21.214:3000/api/sessions' => Http::response([[
                'name' => 'session_auto_core_01',
                'status' => 'WORKING',
                'me' => ['id' => '6285282530736@c.us', 'pushName' => 'Clicked Studio'],
            ]], 200),
        ]);

        $status = app(WhatsappGateway::class)->getSessionStatus();

        $this->assertTrue($status['ok']);
        $this->assertSame('WORKING', $status['status']);
        $this->assertSame('session_auto_core_01', $status['session']);
        $this->assertSame('6285282530736', $status['phone']);

        // Pastikan UI Pengaturan Admin tidak menampilkan form konfigurasi WAHA maupun API key
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertDontSee('waha_api_key')
            ->assertDontSee('env-secret-key');
    }

    public function test_waha_send_text_auto_recovers_core_session_when_default_returns_403(): void
    {
        config()->set('services.whatsapp.provider', 'waha');
        config()->set('services.whatsapp.api_url', 'http://150.109.21.214:3000');
        config()->set('services.whatsapp.api_key', 'env-secret-key');
        config()->set('services.whatsapp.session', 'default');

        Http::fake([
            '150.109.21.214:3000/api/sendText' => Http::sequence()
                ->push(['message' => 'Forbidden', 'statusCode' => 403], 403)
                ->push(['id' => 'recovered_msg_001'], 201),
            '150.109.21.214:3000/api/sessions' => Http::response([[
                'name' => 'session_01m8vmgcfggft68n92ms5f4kb3',
                'status' => 'WORKING',
                'me' => ['id' => '6285282530736@c.us'],
            ]], 200),
        ]);

        $res = app(WhatsappGateway::class)->sendText('081378835553', 'Halo Chris, pembayaran dikonfirmasi!');

        $this->assertTrue($res['success']);
        $this->assertSame('recovered_msg_001', $res['external_message_id']);

        $sendCalls = collect(Http::recorded())->filter(fn ($pair) => str_ends_with($pair[0]->url(), '/api/sendText'))->values();
        $this->assertCount(2, $sendCalls);
        $this->assertSame('default', $sendCalls[0][0]['session']);
        $this->assertSame('session_01m8vmgcfggft68n92ms5f4kb3', $sendCalls[1][0]['session']);
    }
}
