<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Room;
use App\Models\RoomImage;
use App\Enums\RoomStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class RoomService
{
    /**
     * Daftar semua ruangan aktif untuk katalog pelanggan.
     */
    public function getActiveRooms(): Collection
    {
        return Room::where('status', RoomStatus::AKTIF)
            ->with(['images', 'branch'])
            ->get();
    }

    /**
     * Daftar Room Studio yang dapat di-booking secara online (mengecualikan Photo Booth).
     */
    public function getBookableRooms(): Collection
    {
        return $this->getActiveRooms()
            ->filter(fn (Room $room) => $room->isBookableStudio())
            ->values();
    }

    /**
     * Daftar semua studio (admin — termasuk nonaktif).
     */
    public function getAllRoomsAdmin(): Collection
    {
        return Room::with(['images', 'branch'])
            ->orderBy('cabang')
            ->orderBy('nama_room')
            ->get();
    }

    /**
     * Detail studio by id. Hanya studio aktif untuk publik.
     */
    public function getActiveRoomById(int $id): ?Room
    {
        return Room::where('id_room', $id)
            ->where('status', RoomStatus::AKTIF)
            ->with(['images', 'branch'])
            ->first();
    }

    /**
     * Detail studio by id (admin, termasuk nonaktif).
     */
    public function getRoomById(int $id): ?Room
    {
        return Room::with(['images', 'branch'])->find($id);
    }

    private function resolveBranchId(?string $cabang): ?int
    {
        if (!$cabang || !Schema::hasTable('branches')) {
            return null;
        }

        return Branch::where('kode_cabang', $cabang)->value('id_branch');
    }

    /**
     * Buat studio baru. PRD: tidak ada hapus, hanya nonaktif.
     */
    public function createRoom(array $data): Room
    {
        $isBooth = ($data['jenis_room'] ?? '') === 'photo_booth';
        $cabang = $data['cabang'] ?? 'batu_lima';

        return Room::create([
            'nama_room' => $data['nama_room'],
            'cabang' => $cabang,
            'id_branch' => $data['id_branch'] ?? $this->resolveBranchId($cabang),
            'jenis_room' => $data['jenis_room'],
            'deskripsi' => $data['deskripsi'] ?? null,
            'kapasitas' => $data['kapasitas'],
            'harga_per_orang' => array_key_exists('harga_per_orang', $data) && $data['harga_per_orang'] !== null
                ? $data['harga_per_orang']
                : ($isBooth ? 0 : 30000),
            'durasi_menit' => $data['durasi_menit'] ?? 8,
            'jeda_booking_menit' => $data['jeda_booking_menit'] ?? 30,
            'status' => RoomStatus::AKTIF->value,
        ]);
    }

    /**
     * Update studio.
     */
    public function updateRoom(int $id, array $data): ?Room
    {
        $room = Room::find($id);
        if (!$room) return null;

        $cabang = $data['cabang'] ?? $room->cabang;

        $room->update([
            'nama_room' => $data['nama_room'] ?? $room->nama_room,
            'cabang' => $cabang,
            'id_branch' => $data['id_branch'] ?? $this->resolveBranchId($cabang) ?? $room->id_branch,
            'jenis_room' => $data['jenis_room'] ?? $room->jenis_room,
            'deskripsi' => $data['deskripsi'] ?? $room->deskripsi,
            'kapasitas' => $data['kapasitas'] ?? $room->kapasitas,
            'harga_per_orang' => array_key_exists('harga_per_orang', $data) && $data['harga_per_orang'] !== null
                ? $data['harga_per_orang']
                : $room->harga_per_orang,
            'durasi_menit' => array_key_exists('durasi_menit', $data) && $data['durasi_menit'] !== null
                ? $data['durasi_menit']
                : $room->durasi_menit,
            'jeda_booking_menit' => array_key_exists('jeda_booking_menit', $data) && $data['jeda_booking_menit'] !== null
                ? $data['jeda_booking_menit']
                : $room->jeda_booking_menit,
        ]);

        return $room;
    }

    /**
     * Toggle status studio (aktif ↔ nonaktif). PRD: tidak ada hapus.
     */
    public function toggleStatus(int $id): ?Room
    {
        $room = Room::find($id);
        if (!$room) return null;

        $newStatus = $room->status === RoomStatus::AKTIF
            ? RoomStatus::NONAKTIF
            : RoomStatus::AKTIF;

        $room->update(['status' => $newStatus->value]);
        return $room;
    }

    // ── Gambar studio ──

    /**
     * Upload gambar studio.
     */
    public function uploadImage(int $roomId, string $path, ?string $keterangan = null): RoomImage
    {
        return RoomImage::create([
            'id_room' => $roomId,
            'image_url' => $path,
            'keterangan' => $keterangan,
        ]);
    }

    /**
     * Hapus gambar studio.
     */
    public function deleteImage(int $imageId): bool
    {
        $image = RoomImage::find($imageId);
        if (!$image) return false;

        Storage::disk('public')->delete($image->image_url);
        return $image->delete();
    }
}
