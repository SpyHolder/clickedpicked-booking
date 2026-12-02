<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class BookingDetail extends Model
{
    use HasFactory;
    protected $table = 'booking_details';
    protected $primaryKey = 'id_detail';
    protected $fillable = [
        'id_booking',
        'id_room',
        'id_package',
        'tanggal_sesi',
        'jam_mulai',
        'jam_selesai',
        'jam_blok_selesai',
        'jumlah_orang',
        'harga_satuan',
        'harga',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_sesi' => 'date',
            'harga_satuan' => 'decimal:2',
            'harga' => 'decimal:2',
        ];
    }

    public function effectiveBlockEnd(): string
    {
        return (string) ($this->jam_blok_selesai ?: $this->jam_selesai);
    }
    public function booking() { return $this->belongsTo(Booking::class, 'id_booking', 'id_booking'); }
    public function room() { return $this->belongsTo(Room::class, 'id_room', 'id_room'); }
    public function package() { return $this->belongsTo(RoomPackage::class, 'id_package', 'id_package'); }
    public function photoEditRequests() { return $this->hasMany(PhotoEditRequest::class, 'id_detail', 'id_detail'); }
}