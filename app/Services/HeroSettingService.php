<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class HeroSettingService
{
    public const TEXT_DEFAULTS = [
        'hero_title_line_1' => [
            'default' => 'Click the moment,',
            'description' => 'Judul Hero Beranda baris pertama',
        ],
        'hero_title_line_2' => [
            'default' => 'pick the memories.',
            'description' => 'Judul Hero Beranda baris kedua',
        ],
        'hero_subtitle' => [
            'default' => 'Self-photo studio yang private, nyaman, dan bebas berekspresi.',
            'description' => 'Subjudul Hero Beranda',
        ],
        'hero_tagline' => [
            'default' => 'SELF PHOTO | PRIVATE SPACE | YOUR MOMENT',
            'description' => 'Tagline ringkas di bawah subjudul Hero Beranda',
        ],
        'hero_cta_label' => [
            'default' => 'Pesan Sekarang',
            'description' => 'Teks tombol utama Hero Beranda',
        ],
    ];

    public const IMAGE_SLOTS = [
        1 => [
            'key' => 'hero_image_1',
            'label' => 'Foto Utama Hero (Besar)',
            'default_asset' => 'assets/img/photo-f39702528-960.jpg',
            'alt' => 'Ruang self-photo studio Clicked Picked Studios',
        ],
        2 => [
            'key' => 'hero_image_2',
            'label' => 'Foto Sorotan #2',
            'default_asset' => 'assets/img/photo-c823-960.jpg',
            'alt' => 'Suasana sesi foto mandiri di studio',
        ],
        3 => [
            'key' => 'hero_image_3',
            'label' => 'Foto Sorotan #3',
            'default_asset' => 'assets/img/photo-d88-960.jpg',
            'alt' => 'Pencahayaan dan backdrop studio foto',
        ],
        4 => [
            'key' => 'hero_image_4',
            'label' => 'Foto Sorotan #4',
            'default_asset' => 'assets/img/photo-f19490668-960.jpg',
            'alt' => 'Hasil cetak photostrip Clicked Picked Studios',
        ],
    ];

    /**
     * Ambil seluruh konfigurasi teks & gambar Hero Beranda (dengan fallback aman).
     *
     * @return array{
     *     title_line_1: string,
     *     title_line_2: string,
     *     subtitle: string,
     *     tagline: string,
     *     cta_label: string,
     *     images: array<int, array{slot: int, key: string, label: string, path: string, url: string, alt: string, is_custom: bool}>
     * }
     */
    public function get(): array
    {
        $allKeys = array_merge(
            array_keys(self::TEXT_DEFAULTS),
            array_column(self::IMAGE_SLOTS, 'key')
        );

        $stored = [];
        try {
            $stored = Setting::whereIn('key', $allKeys)->pluck('value', 'key')->all();
        } catch (\Throwable $e) {
            $stored = [];
        }

        $read = fn (string $key, string $default): string => array_key_exists($key, $stored)
            ? trim((string) $stored[$key])
            : $default;

        $title1 = $read('hero_title_line_1', self::TEXT_DEFAULTS['hero_title_line_1']['default']);
        $title2 = $read('hero_title_line_2', self::TEXT_DEFAULTS['hero_title_line_2']['default']);
        $subtitle = $read('hero_subtitle', self::TEXT_DEFAULTS['hero_subtitle']['default']);
        $tagline = $read('hero_tagline', self::TEXT_DEFAULTS['hero_tagline']['default']);
        $ctaLabel = $read('hero_cta_label', self::TEXT_DEFAULTS['hero_cta_label']['default']);

        $images = [];
        foreach (self::IMAGE_SLOTS as $slot => $meta) {
            $storedPath = $read($meta['key'], '');
            $isCustom = $storedPath !== '';
            $url = $isCustom
                ? (str_starts_with($storedPath, 'http') ? $storedPath : asset('storage/' . $storedPath))
                : asset($meta['default_asset']);

            $images[$slot] = [
                'slot' => $slot,
                'key' => $meta['key'],
                'label' => $meta['label'],
                'path' => $storedPath,
                'url' => $url,
                'alt' => $meta['alt'],
                'is_custom' => $isCustom,
            ];
        }

        return [
            'title_line_1' => $title1 !== '' ? $title1 : self::TEXT_DEFAULTS['hero_title_line_1']['default'],
            'title_line_2' => $title2 !== '' ? $title2 : self::TEXT_DEFAULTS['hero_title_line_2']['default'],
            'subtitle' => $subtitle !== '' ? $subtitle : self::TEXT_DEFAULTS['hero_subtitle']['default'],
            'tagline' => $tagline,
            'cta_label' => $ctaLabel !== '' ? $ctaLabel : self::TEXT_DEFAULTS['hero_cta_label']['default'],
            'images' => $images,
        ];
    }

    /**
     * Simpan perubahan teks & foto Hero Beranda ke tabel settings.
     *
     * @param array<string, mixed> $validated
     * @param array<int, UploadedFile|null> $files
     * @param array<int, bool> $removeFlags
     */
    public function save(array $validated, array $files = [], array $removeFlags = []): void
    {
        foreach (self::TEXT_DEFAULTS as $key => $meta) {
            if (!array_key_exists($key, $validated)) {
                continue;
            }
            $value = trim((string) ($validated[$key] ?? ''));
            Setting::setValue($key, $value, 'text', $meta['description']);
        }

        foreach (self::IMAGE_SLOTS as $slot => $meta) {
            $key = $meta['key'];
            $currentPath = trim((string) Setting::getValue($key, ''));
            $uploaded = $files[$slot] ?? null;

            if ($uploaded instanceof UploadedFile && $uploaded->isValid()) {
                $this->deleteLocalFile($currentPath);
                $newPath = $uploaded->store('settings/hero', 'public');
                Setting::setValue($key, $newPath, 'image', 'Gambar ' . $meta['label']);
            } elseif (!empty($removeFlags[$slot]) && $currentPath !== '') {
                $this->deleteLocalFile($currentPath);
                Setting::setValue($key, '', 'image', 'Gambar ' . $meta['label']);
            }
        }
    }

    private function deleteLocalFile(string $path): void
    {
        if ($path !== '' && !str_starts_with($path, 'http')) {
            Storage::disk('public')->delete($path);
        }
    }
}
