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
}
