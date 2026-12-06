<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class Branch extends Model
{
    use HasFactory;

    protected $table = 'branches';
    protected $primaryKey = 'id_branch';

    protected $fillable = [
        'kode_cabang',
        'nama_cabang',
        'nama_studio',
        'alamat',
        'kota',
        'deskripsi',
        'no_whatsapp',
        'google_maps_url',
        'google_maps_embed_url',
        'jam_buka_weekday',
        'jam_tutup_weekday',
        'jam_buka_weekend',
        'jam_tutup_weekend',
        'jam_slot_mulai',
        'jam_slot_selesai',
        'bisa_booking',
        'urutan',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'bisa_booking' => 'boolean',
            'urutan' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class, 'id_branch', 'id_branch');
    }

    public function weekdayHoursLabel(): string
    {
        return $this->formatDotTime($this->jam_buka_weekday ?: '13:00')
            . ' – '
            . $this->formatDotTime($this->jam_tutup_weekday ?: '22:00')
            . ' WIB';
    }

    public function weekendHoursLabel(): string
    {
        return $this->formatDotTime($this->jam_buka_weekend ?: '11:00')
            . ' – '
            . $this->formatDotTime($this->jam_tutup_weekend ?: '22:00')
            . ' WIB';
    }

    public function compactHoursSummary(): string
    {
        return 'Sen–Kam '
            . $this->formatDotTime($this->jam_buka_weekday ?: '13:00') . '–' . $this->formatDotTime($this->jam_tutup_weekday ?: '22:00')
            . ' · Jum–Min '
            . $this->formatDotTime($this->jam_buka_weekend ?: '11:00') . '–' . $this->formatDotTime($this->jam_tutup_weekend ?: '22:00')
            . ' WIB';
    }

    private function formatDotTime(string $time): string
    {
        return str_replace(':', '.', substr(trim($time), 0, 5));
    }

    /**
     * Kembalikan tautan Google Maps yang valid untuk cabang ini.
     * URL OpenStreetMap lama atau URL kosong otomatis diganti pencarian Google Maps.
     */
    public function resolvedMapsUrl(): string
    {
        $url = trim((string) ($this->google_maps_url ?? ''));
        if ($url !== '' && ! str_contains(strtolower($url), 'openstreetmap.org') && filter_var($url, FILTER_VALIDATE_URL)) {
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
            if (in_array($scheme, ['http', 'https'], true)) {
                return $url;
            }
        }

        $query = trim(implode(' ', array_filter([
            $this->nama_studio,
            $this->alamat,
            $this->kota,
        ])));

        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($query !== '' ? $query : 'Clicked Picked Studios Tanjungpinang');
    }

    /**
     * Ekstrak URL src jika admin menempelkan tag <iframe> penuh dari Google Maps.
     */
    public static function extractEmbedSrc(?string $input): ?string
    {
        $value = trim((string) $input);
        if ($value === '') {
            return null;
        }

        if (preg_match('/<iframe[^>]+src=["\']([^"\']+)["\']/i', $value, $matches)) {
            return trim($matches[1]);
        }

        return $value;
    }

    /**
     * Daftar cabang aktif terurut dengan fallback aman bila tabel belum dimigrasi.
     */
    public static function activeDisplayList(): Collection
    {
        return once(function () {
            try {
                $rows = static::where('is_active', true)
                    ->orderBy('urutan')
                    ->orderBy('id_branch')
                    ->get();

                if ($rows->isNotEmpty()) {
                    return $rows;
                }
            } catch (\Throwable $e) {
                // Fallback ke definisi default di bawah saat schema belum siap
            }

            return static::fallbackCollection();
        });
    }

    public static function allOrderedSafely(): Collection
    {
        try {
            if (Schema::hasTable('branches')) {
                $rows = static::orderBy('urutan')->orderBy('id_branch')->get();
                if ($rows->isNotEmpty()) {
                    return $rows;
                }
            }
        } catch (\Throwable $e) {
            // Fallback ke definisi default di bawah
        }

        return static::fallbackCollection();
    }

    public static function fallbackCollection(): Collection
    {
        $collection = new Collection();
        foreach (static::defaultSeedRows() as $idx => $row) {
            $branch = new static($row);
            $branch->id_branch = $idx + 1;
            $collection->push($branch);
        }

        return $collection;
    }

    /**
     * Data awal resmi cabang Clicked Picked Studios.
     */
    public static function defaultSeedRows(): array
    {
        return [
            [
                'kode_cabang' => 'batu_lima',
                'nama_cabang' => 'Batu 5',
                'nama_studio' => 'Clicked Picked Studios',
                'alamat' => 'Jl. Merdeka, Batu 5 Atas',
                'kota' => 'Tanjungpinang',
                'deskripsi' => 'Sesi Photo Studio privat dengan lighting terkalibrasi dan Photo Booth walk-in. Pas untuk wisuda, couple, sahabat, atau keluarga.',
                'no_whatsapp' => null,
                'google_maps_url' => 'https://www.google.com/maps/search/?api=1&query=Clicked+Picked+Studios+Tanjungpinang',
                'google_maps_embed_url' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d63828.67766026219!2d104.37585773125004!3d0.9303469000000186!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d9736737b26eb3%3A0x41c6c8966b6a3f0e!2sClicked%20Picked%20Studios!5e0!3m2!1sid!2sid!4v1796204068287!5m2!1sid!2sid',
                'jam_buka_weekday' => '13:00',
                'jam_tutup_weekday' => '22:00',
                'jam_buka_weekend' => '11:00',
                'jam_tutup_weekend' => '22:00',
                'jam_slot_mulai' => '08:00',
                'jam_slot_selesai' => '21:00',
                'bisa_booking' => true,
                'urutan' => 1,
                'is_active' => true,
            ],
            [
                'kode_cabang' => 'jalan_merdeka',
                'nama_cabang' => 'Jalan Merdeka',
                'nama_studio' => 'Clicked Picked Studios 2',
                'alamat' => 'Jl. Merdeka, Kota Lama',
                'kota' => 'Tanjungpinang',
                'deskripsi' => 'Pusat Korean Photobooth mandiri di Kota Lama. Mampir langsung tanpa reservasi, pilih frame langsung di layar PC booth.',
                'no_whatsapp' => null,
                'google_maps_url' => 'https://www.google.com/maps/search/?api=1&query=Clicked+Picked+Studios+2+Tanjungpinang',
                'google_maps_embed_url' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d63828.67766026219!2d104.37585773125004!3d0.9303469000000186!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d96ddd1f3cd587%3A0xabf21ff3cbd270ad!2sClicked%20Picked%20Studios%202!5e0!3m2!1sid!2sid!4v1796204079468!5m2!1sid!2sid',
                'jam_buka_weekday' => '13:00',
                'jam_tutup_weekday' => '22:00',
                'jam_buka_weekend' => '11:00',
                'jam_tutup_weekend' => '22:00',
                'jam_slot_mulai' => '08:00',
                'jam_slot_selesai' => '21:00',
                'bisa_booking' => false,
                'urutan' => 2,
                'is_active' => true,
            ],
        ];
    }
}
