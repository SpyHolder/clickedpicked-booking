<?php

namespace App\Models;

use App\Enums\CabangStudio;
use App\Enums\JenisRoom;
use App\Enums\RoomStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Room extends Model
{
    use HasFactory;

    protected $table = 'rooms';
    protected $primaryKey = 'id_room';

    protected $fillable = [
        'nama_room',
        'cabang',
        'id_branch',
        'jenis_room',
        'deskripsi',
        'kapasitas',
        'harga_per_orang',
        'durasi_menit',
        'jeda_booking_menit',
        'status',
    ];

    protected static function booted(): void
    {
        static::saving(function (Room $room) {
            try {
                if (!Schema::hasTable('branches') || !Schema::hasColumn('rooms', 'id_branch')) {
                    return;
                }

                if ($room->isDirty('id_branch') && $room->id_branch) {
                    $branch = Branch::find($room->id_branch);
                    if ($branch) {
                        $room->cabang = $branch->kode_cabang;
                    }
                    return;
                }

                if ($room->isDirty('cabang') || empty($room->id_branch)) {
                    $code = (string) ($room->cabang instanceof CabangStudio ? $room->cabang->value : ($room->cabang ?: 'batu_lima'));
                    $branchId = Branch::where('kode_cabang', $code)->value('id_branch');
                    if ($branchId) {
                        $room->id_branch = $branchId;
                    }
                }
            } catch (\Throwable $e) {
                // Abaikan jika schema belum dimigrasi penuh
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => RoomStatus::class,
            'id_branch' => 'integer',
            'harga_per_orang' => 'decimal:2',
            'durasi_menit' => 'integer',
            'jeda_booking_menit' => 'integer',
        ];
    }

    public function branchModel(): ?Branch
    {
        if ($this->relationLoaded('branch') && $this->branch) {
            return $this->branch;
        }

        try {
            if (Schema::hasTable('branches')) {
                if (!empty($this->id_branch)) {
                    $found = Branch::find($this->id_branch);
                    if ($found) {
                        return $found;
                    }
                }

                $code = (string) ($this->cabang instanceof CabangStudio ? $this->cabang->value : $this->cabang);
                if ($code !== '') {
                    $found = Branch::where('kode_cabang', $code)->first();
                    if ($found) {
                        return $found;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Gunakan fallback default
        }

        $code = (string) ($this->cabang instanceof CabangStudio ? $this->cabang->value : $this->cabang);
        return Branch::fallbackCollection()->firstWhere('kode_cabang', $code);
    }

    /**
     * Label resmi cabang studio dari data branch (dengan fallback enum).
     */
    public function getCabangLabelAttribute(): string
    {
        if ($branch = $this->branchModel()) {
            return $branch->nama_cabang;
        }

        if ($this->cabang instanceof CabangStudio) {
            return $this->cabang->label();
        }

        $cabang = (string) $this->cabang;
        if ($enum = CabangStudio::tryFrom($cabang)) {
            return $enum->label();
        }

        return str_contains(strtolower($cabang), 'merdeka') ? 'Jalan Merdeka' : 'Batu 5';
    }

    /**
     * Label resmi jenis ruangan (Photo Studio atau Photo Booth).
     */
    public function getJenisRoomLabelAttribute(): string
    {
        if ($this->jenis_room instanceof JenisRoom) {
            return $this->jenis_room->label();
        }

        $jenis = (string) $this->jenis_room;
        if ($enum = JenisRoom::tryFrom($jenis)) {
            return $enum->label();
        }

        if ($this->isPhotoBooth()) {
            return 'Photo Booth';
        }

        return 'Photo Studio';
    }

    /**
     * Nama lengkap ruangan beserta cabang dan jenis.
     */
    public function getNamaLengkapAttribute(): string
    {
        return "{$this->cabang_label} — {$this->nama_room} ({$this->jenis_room_label})";
    }

    /**
     * Apakah ruangan ini adalah Photo Booth (Walk-in only, tidak bisa di-booking online).
     */
    public function isPhotoBooth(): bool
    {
        $jenis = strtolower((string) ($this->jenis_room instanceof JenisRoom ? $this->jenis_room->value : $this->jenis_room));
        $nama = strtolower((string) $this->nama_room);

        return $jenis === 'photo_booth'
            || str_contains($jenis, 'booth')
            || str_contains($nama, 'booth');
    }

    /**
     * Sistem booking hanya berlaku untuk Room Studio (bukan Photo Booth).
     */
    public function isBookableStudio(): bool
    {
        return !$this->isPhotoBooth();
    }

    public function sessionDurationMenit(): int
    {
        return max(1, (int) ($this->durasi_menit ?: 8));
    }

    public function slotIntervalMenit(): int
    {
        return max(1, (int) ($this->jeda_booking_menit ?: 30));
    }

    public function blockingDurationMenit(): int
    {
        return max($this->sessionDurationMenit(), $this->slotIntervalMenit());
    }

    public function pricePerPerson(): float
    {
        return max(0.0, (float) ($this->harga_per_orang ?? 0));
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'id_branch', 'id_branch');
    }

    public function images()
    {
        return $this->hasMany(RoomImage::class, 'id_room', 'id_room');
    }

    public function bookingDetails()
    {
        return $this->hasMany(BookingDetail::class, 'id_room', 'id_room');
    }

    public function photoEditRequests()
    {
        return $this->hasMany(PhotoEditRequest::class, 'id_room', 'id_room');
    }
}
