<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Frame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminFrameManagementTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::create([
            'nama' => 'Admin Frame',
            'email' => 'frame-admin@clicked.studio',
            'password' => Hash::make('password123'),
            'no_hp' => '6281111111111',
            'is_active' => true,
        ]);
    }

    public function test_admin_can_create_and_update_frame_without_warna_aksen_field(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.frames.store'), [
                'kode_frame' => 'fr-99',
                'nama_frame' => 'Minimalist Strip',
                'jumlah_slot' => 3,
                'deskripsi' => 'Deskripsi awal',
                'preview' => UploadedFile::fake()->create('strip.png', 100, 'image/png'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $frame = Frame::where('kode_frame', 'FR-99')->firstOrFail();
        $this->assertSame('#172033', $frame->warna_aksen);
        $this->assertNotNull($frame->preview_path);
        Storage::disk('public')->assertExists($frame->preview_path);

        // Update tanpa mengirim warna_aksen maupun preview baru
        $frame->update(['warna_aksen' => '#7b2631']);

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.frames.update', $frame->id_frame), [
                'kode_frame' => 'fr-99a',
                'nama_frame' => 'Minimalist Strip Updated',
                'jumlah_slot' => 4,
                'deskripsi' => 'Deskripsi baru',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $frame->refresh();
        $this->assertSame('FR-99A', $frame->kode_frame);
        $this->assertSame('Minimalist Strip Updated', $frame->nama_frame);
        $this->assertSame(4, $frame->jumlah_slot);
        $this->assertSame('#7b2631', $frame->warna_aksen);
        $this->assertSame('Deskripsi baru', $frame->deskripsi);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.frames.index'))
            ->assertOk()
            ->assertSee('FR-99A')
            ->assertSee('Minimalist Strip Updated');
    }
}
