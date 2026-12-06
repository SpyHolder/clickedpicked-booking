<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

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
    }

    public function test_guest_cannot_access_admin_settings(): void
    {
        $this->get(route('admin.settings.edit'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_admin_can_view_and_update_qris_and_wa_templates(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Pengaturan QRIS')
            ->assertSee('Template Pesan WhatsApp');

        $qrisFile = UploadedFile::fake()->image('qris-studio.png', 400, 400);

        $response = $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.update'), [
                'qris_image' => $qrisFile,
                'wa_template_booking_pending' => 'Pending {nama} {kode_booking} {total_harga}',
                'wa_template_booking_confirmed' => 'Confirmed {nama} {kode_booking}',
                'wa_template_booking_rejected' => 'Rejected {nama} {kode_booking}',
                'wa_template_edit_delivery' => 'Delivery {nama} {kode_request} {link_drive}',
            ]);

        $response->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('success');

        $savedQrisPath = Setting::getValue('qris_image');
        $this->assertNotEmpty($savedQrisPath);
        Storage::disk('public')->assertExists($savedQrisPath);

        $this->assertSame('Pending {nama} {kode_booking} {total_harga}', Setting::getValue('wa_template_booking_pending'));
        $this->assertSame('Confirmed {nama} {kode_booking}', Setting::getValue('wa_template_booking_confirmed'));
        $this->assertSame('Rejected {nama} {kode_booking}', Setting::getValue('wa_template_booking_rejected'));
        $this->assertSame('Delivery {nama} {kode_request} {link_drive}', Setting::getValue('wa_template_edit_delivery'));

        // Pastikan gambar QRIS terpakai di halaman pembayaran pelanggan
        $booking = Booking::create([
            'kode_booking' => 'BK-SETT1234',
            'nama_pelanggan' => 'Budi',
            'no_hp_pelanggan' => '6281234567890',
            'tanggal_booking' => now()->toDateString(),
            'status_booking' => BookingStatus::PENDING->value,
            'total_harga' => 120000,
        ]);

        $this->get(route('booking.payment', $booking->kode_booking))
            ->assertOk()
            ->assertSee($savedQrisPath);
    }

    public function test_admin_can_remove_existing_qris_image(): void
    {
        Storage::fake('public');
        $oldPath = UploadedFile::fake()->image('old-qris.png')->store('settings', 'public');
        Setting::setValue('qris_image', $oldPath, 'image', 'QRIS');

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.update'), [
                'remove_qris' => '1',
                'wa_template_booking_pending' => 'Pending {nama}',
                'wa_template_booking_confirmed' => 'Confirmed {nama}',
                'wa_template_booking_rejected' => 'Rejected {nama}',
                'wa_template_edit_delivery' => 'Delivery {nama}',
            ])
            ->assertRedirect(route('admin.settings.edit'));

        Storage::disk('public')->assertMissing($oldPath);
        $this->assertSame('', Setting::getValue('qris_image'));
    }

    public function test_admin_can_customize_hero_copy_and_images_and_reset_image(): void
    {
        Storage::fake('public');

        // Default hero copy tampil di Beranda
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Click the moment,')
            ->assertSee('pick the memories.')
            ->assertSee('Self-photo studio yang private, nyaman, dan bebas berekspresi.')
            ->assertSee('SELF PHOTO | PRIVATE SPACE | YOUR MOMENT')
            ->assertSee('Pesan Sekarang');

        $heroPhoto = UploadedFile::fake()->image('hero-utama.jpg', 1200, 900);

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.hero.update'), [
                'hero_title_line_1' => 'Capture your story,',
                'hero_title_line_2' => 'keep the vibe.',
                'hero_subtitle' => 'Studio foto privat paling nyaman di Tanjungpinang.',
                'hero_tagline' => 'PRIVATE STUDIO | GOOD LIGHT | INSTANT PRINT',
                'hero_cta_label' => 'Booking Studio',
                'hero_image_1' => $heroPhoto,
            ])
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('success');

        $savedHeroPath = Setting::getValue('hero_image_1');
        $this->assertNotEmpty($savedHeroPath);
        Storage::disk('public')->assertExists($savedHeroPath);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Capture your story,')
            ->assertSee('keep the vibe.')
            ->assertSee('Studio foto privat paling nyaman di Tanjungpinang.')
            ->assertSee('PRIVATE STUDIO | GOOD LIGHT | INSTANT PRINT')
            ->assertSee('Booking Studio')
            ->assertSee($savedHeroPath);

        // Reset gambar hero #1 kembali ke default
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.hero.update'), [
                'hero_title_line_1' => 'Capture your story,',
                'hero_title_line_2' => 'keep the vibe.',
                'hero_subtitle' => 'Studio foto privat paling nyaman di Tanjungpinang.',
                'hero_tagline' => 'PRIVATE STUDIO | GOOD LIGHT | INSTANT PRINT',
                'hero_cta_label' => 'Booking Studio',
                'remove_hero_image_1' => '1',
            ])
            ->assertRedirect(route('admin.settings.edit'));

        Storage::disk('public')->assertMissing($savedHeroPath);
        $this->assertSame('', Setting::getValue('hero_image_1'));
    }

    public function test_admin_can_run_allowlisted_developer_tools_and_rejects_unknown_action(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Developer Tools')
            ->assertSee('Bersihkan Semua Cache')
            ->assertSee('Jalankan Migrasi DB');

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.dev-tools.run'), [
                'action' => 'view_clear',
            ])
            ->assertRedirect(route('admin.settings.edit') . '#developer-tools')
            ->assertSessionHas('success')
            ->assertSessionHas('dev_tool_result.command', 'view:clear');

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.dev-tools.run'), [
                'action' => 'migrate_fresh',
            ])
            ->assertRedirect(route('admin.settings.edit') . '#developer-tools')
            ->assertSessionHas('error');
    }
}
