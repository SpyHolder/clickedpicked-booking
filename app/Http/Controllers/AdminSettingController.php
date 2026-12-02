<?php

namespace App\Http\Controllers;

use App\Http\Requests\SettingRequest;
use App\Models\Setting;
use App\Services\GoogleDriveStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminSettingController extends Controller
{
    public function __construct(
        private readonly GoogleDriveStorage $driveStorage,
    ) {}
    /**
     * Daftar template WhatsApp beserta nilai bawaan dan placeholder yang didukung.
     */
    private const WA_TEMPLATE_DEFINITIONS = [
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

    /**
     * Tampilkan halaman pengaturan QRIS dan template pesan WhatsApp.
     */
    public function edit(): View
    {
        $templates = [];
        foreach (self::WA_TEMPLATE_DEFINITIONS as $key => $meta) {
            $templates[$key] = [
                'label' => $meta['label'],
                'value' => (string) Setting::getValue($key, $meta['default']),
                'placeholders' => $meta['placeholders'],
            ];
        }

        return view('admin.settings.edit', [
            'qrisImage' => (string) Setting::getValue('qris_image', ''),
            'templates' => $templates,
            'driveStatus' => $this->driveStorage->getConnectionStatus(),
            'driveFolderId' => $this->driveStorage->getEditedFolderId(),
            'driveRawFolderId' => $this->driveStorage->getRawFolderId(),
            'driveRedirectUri' => route('admin.settings.google-drive.callback'),
        ]);
    }

    /**
     * Simpan Folder Induk Google Drive untuk hasil edit foto (publik via link).
     */
    public function updateEditedFolder(Request $request): RedirectResponse
    {
        return $this->saveDriveFolderSetting(
            $request,
            field: 'google_drive_folder_id',
            settingKey: 'google_drive_folder_id',
            description: 'ID Folder Induk Google Drive untuk hasil edit & frame',
            label: 'Folder Induk Hasil Edit',
        );
    }

    /**
     * Simpan Folder Induk Google Drive untuk foto mentah (raw sesi) secara terpisah dari folder hasil edit.
     */
    public function updateRawFolder(Request $request): RedirectResponse
    {
        return $this->saveDriveFolderSetting(
            $request,
            field: 'google_drive_raw_folder_id',
            settingKey: 'google_drive_raw_folder_id',
            description: 'ID Folder Induk Google Drive untuk foto mentah (raw sesi studio, private)',
            label: 'Folder Induk Foto Mentah (Raw Sesi)',
        );
    }

    private function saveDriveFolderSetting(
        Request $request,
        string $field,
        string $settingKey,
        string $description,
        string $label,
    ): RedirectResponse {
        $validated = $request->validate([
            $field => 'nullable|string|max:500',
        ]);

        $folderId = trim((string) ($validated[$field] ?? ''));
        if ($folderId !== '' && preg_match('#/folders/([a-zA-Z0-9_-]+)#', $folderId, $matches)) {
            $folderId = $matches[1];
        }

        if ($folderId === '') {
            Setting::where('key', $settingKey)->delete();

            return redirect()
                ->route('admin.settings.edit')
                ->with('success', "Pengaturan {$label} dikosongkan (mengikuti nilai .env bila ada).");
        }

        Setting::setValue($settingKey, $folderId, 'text', $description);

        return redirect()
            ->route('admin.settings.edit')
            ->with('success', "{$label} berhasil disimpan.");
    }

    /**
     * Arahkan admin ke layar otorisasi OAuth 2.0 Google Drive.
     */
    public function connectGoogleDrive(Request $request): RedirectResponse
    {
        $status = $this->driveStorage->getConnectionStatus();
        if (!$status['has_client_config']) {
            return redirect()
                ->route('admin.settings.edit')
                ->with('error', 'GOOGLE_DRIVE_CLIENT_ID dan GOOGLE_DRIVE_CLIENT_SECRET belum diisi di file .env.');
        }

        $state = Str::random(40);
        $request->session()->put('google_drive_oauth_state', $state);

        $authUrl = $this->driveStorage->buildAuthorizationUrl(
            route('admin.settings.google-drive.callback'),
            $state
        );

        return redirect()->away($authUrl);
    }

    /**
     * Tangani callback OAuth 2.0 dari Google, lalu simpan Refresh Token terenkripsi.
     */
    public function googleDriveCallback(Request $request): RedirectResponse
    {
        if ($request->filled('error')) {
            return redirect()
                ->route('admin.settings.edit')
                ->with('error', 'Otorisasi Google Drive dibatalkan atau ditolak (' . $request->string('error') . ').');
        }

        $expectedState = (string) $request->session()->pull('google_drive_oauth_state', '');
        $incomingState = (string) $request->query('state', '');
        if ($expectedState === '' || $incomingState === '' || !hash_equals($expectedState, $incomingState)) {
            return redirect()
                ->route('admin.settings.edit')
                ->with('error', 'Sesi otorisasi Google Drive tidak valid atau kedaluwarsa. Silakan ulangi kembali.');
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            return redirect()
                ->route('admin.settings.edit')
                ->with('error', 'Kode otorisasi Google Drive tidak ditemukan pada respons.');
        }

        try {
            $result = $this->driveStorage->exchangeCodeAndStoreToken(
                $code,
                route('admin.settings.google-drive.callback')
            );
            $emailSuffix = !empty($result['email']) ? ' (' . $result['email'] . ')' : '';

            return redirect()
                ->route('admin.settings.edit')
                ->with('success', 'Google Drive berhasil dihubungkan' . $emailSuffix . '.');
        } catch (\Throwable $e) {
            return redirect()
                ->route('admin.settings.edit')
                ->with('error', 'Gagal menghubungkan Google Drive: ' . $e->getMessage());
        }
    }

    /**
     * Putuskan koneksi OAuth Google Drive yang tersimpan pada pengaturan.
     */
    public function disconnectGoogleDrive(): RedirectResponse
    {
        $this->driveStorage->disconnectOAuth();

        return redirect()
            ->route('admin.settings.edit')
            ->with('success', 'Koneksi OAuth Google Drive telah diputuskan.');
    }

    /**
     * Simpan perubahan gambar QRIS studio dan template pesan WhatsApp.
     */
    public function update(SettingRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $currentQris = (string) Setting::getValue('qris_image', '');

        if ($request->hasFile('qris_image')) {
            $this->deleteLocalQrisFile($currentQris);
            $newPath = $request->file('qris_image')->store('settings', 'public');
            Setting::setValue('qris_image', $newPath, 'image', 'Path gambar QRIS untuk pembayaran');
        } elseif ($request->boolean('remove_qris') && $currentQris !== '') {
            $this->deleteLocalQrisFile($currentQris);
            Setting::setValue('qris_image', '', 'image', 'Path gambar QRIS untuk pembayaran');
        }

        foreach (self::WA_TEMPLATE_DEFINITIONS as $key => $meta) {
            Setting::setValue($key, trim($validated[$key]), 'text', $meta['deskripsi']);
        }

        return redirect()
            ->route('admin.settings.edit')
            ->with('success', 'Pengaturan QRIS dan template WhatsApp berhasil diperbarui.');
    }

    /**
     * Hapus berkas QRIS lokal lama pada disk public bila ada.
     */
    private function deleteLocalQrisFile(string $path): void
    {
        if ($path !== '' && !str_starts_with($path, 'http')) {
            Storage::disk('public')->delete($path);
        }
    }
}
