<?php

namespace Tests\Feature;

use App\Enums\RoomStatus;
use App\Models\Admin;
use App\Models\Room;
use chillerlan\QRCode\QRCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudioQrCodeTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;
    private Room $studio;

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

        $this->studio = Room::create([
            'nama_room' => 'Room 2',
            'cabang' => 'batu_lima',
            'jenis_room' => 'photo_studio',
            'kapasitas' => 8,
            'status' => RoomStatus::AKTIF->value,
        ]);
    }

    public function test_guest_cannot_download_studio_qr(): void
    {
        $this->get(route('admin.studio.qr.download', $this->studio->id_room))
            ->assertRedirect(route('admin.login'));
    }

    public function test_admin_qr_page_displays_real_generated_svg_for_room_edit_url(): void
    {
        $expectedUrl = route('edit-foto.form', $this->studio->id_room);

        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.studio.qr', $this->studio->id_room));

        $response->assertOk()
            ->assertSee($expectedUrl)
            ->assertSee('class="qr-svg', false)
            ->assertDontSee('ID #' . $this->studio->id_room);
    }

    public function test_admin_can_download_scannable_png_and_svg_qr_codes(): void
    {
        $expectedUrl = route('edit-foto.form', $this->studio->id_room);

        // 1. Download PNG dan decode kembali menjadi URL asli untuk memastikan 100% bisa dipindai
        $pngResponse = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.studio.qr.download', [$this->studio->id_room, 'format' => 'png']));

        $pngResponse->assertOk();
        $this->assertStringContainsString('image/png', (string) $pngResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('.png', (string) $pngResponse->headers->get('Content-Disposition'));

        $decoded = (string) (new QRCode())->readFromBlob($pngResponse->getContent());
        $this->assertSame($expectedUrl, $decoded);

        // 2. Download SVG
        $svgResponse = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.studio.qr.download', [$this->studio->id_room, 'format' => 'svg']));

        $svgResponse->assertOk();
        $this->assertStringContainsString('image/svg+xml', (string) $svgResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('.svg', (string) $svgResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('<svg', $svgResponse->getContent());
    }
}
