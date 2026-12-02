<?php

namespace App\Services;

use App\Contracts\DriveStorage;
use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Models\Booking;
use App\Models\BookingDetail;
use App\Models\Room;
use App\Utils\PhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BookingService
{
    public function __construct(
        private ?DriveStorage $driveStorage = null,
    ) {}

    private function drive(): DriveStorage
    {
        return $this->driveStorage ??= app(DriveStorage::class);
    }

    /**
     * Generate kode booking: BK-XXXXXXXX (8 karakter dari base-32).
     * PRD 4.3 (dikonfirmasi).
     */
    private function generateBookingCode(): string
    {
        // 32 simbol: 0-9 dan A-V (tanpa huruf yang bisa tertukar: I,O,W,X,Y,Z)
        $chars = '0123456789ABCDEFGHJKLMNPQRSTUV';

        do {
            $code = 'BK-';
            for ($i = 0; $i < 8; $i++) {
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }
        } while (Booking::where('kode_booking', $code)->exists());

        return $code;
    }

    /**
     * PRD 7.1 langkah 2: Kunci slot dan buat booking dalam satu transaksi.
     * Memakai lockForUpdate() untuk mencegah double-booking.
     *
     * @return array{success: bool, message: string, booking: ?Booking}
     */
    public function lockSlotAndCreateBooking(array $draft, array $slotData): array
    {
        return DB::transaction(function () use ($draft, $slotData) {
            $room = Room::where('id_room', $draft['id_room'])
                ->where('status', RoomStatus::AKTIF)
                ->first();

            if (!$room || $room->isPhotoBooth()) {
                return ['success' => false, 'message' => 'Studio tidak ditemukan atau tidak aktif', 'booking' => null];
            }

            $jumlahOrang = (int) ($slotData['jumlah_orang'] ?? 0);
            if ($jumlahOrang < 1) {
                return ['success' => false, 'message' => 'Jumlah peserta minimal 1 orang.', 'booking' => null];
            }

            if ($jumlahOrang > (int) $room->kapasitas) {
                return ['success' => false, 'message' => "Jumlah peserta maksimal {$room->kapasitas} orang sesuai kapasitas studio.", 'booking' => null];
            }

            $tanggalSesi = $slotData['tanggal_sesi'];
            $jamMulai = $slotData['jam_mulai'];
            $startCarbon = Carbon::createFromFormat('H:i', $jamMulai);
            $jamSelesai = $startCarbon->copy()->addMinutes($room->sessionDurationMenit())->format('H:i');
            $jamBlokSelesai = $startCarbon->copy()->addMinutes($room->blockingDurationMenit())->format('H:i');

            [$slotStartBound, $slotEndBound] = $this->resolveSlotBounds($room);

            if ($jamMulai < $slotStartBound || $jamBlokSelesai > $slotEndBound) {
                return ['success' => false, 'message' => "Jam sesi harus berada dalam jam operasional studio ({$slotStartBound} - {$slotEndBound}).", 'booking' => null];
            }

            if ($tanggalSesi === now()->toDateString() && $jamMulai <= now()->format('H:i')) {
                return ['success' => false, 'message' => 'Jam sesi yang dipilih sudah terlewat untuk hari ini.', 'booking' => null];
            }

            // Cek bentrok blok penuh (jeda antar booking) dengan lockForUpdate
            $activeBookingsForDay = $this->activeDayBookingsQuery((int) $draft['id_room'], $tanggalSesi)
                ->lockForUpdate()
                ->get(['id_detail', 'jam_mulai', 'jam_selesai', 'jam_blok_selesai']);

            if ($this->hasTimeConflict($activeBookingsForDay, $jamMulai, $jamBlokSelesai)) {
                return ['success' => false, 'message' => 'Slot sudah terisi. Silakan pilih slot lain.', 'booking' => null];
            }

            $hargaSatuan = $room->pricePerPerson();
            $totalHarga = round($hargaSatuan * $jumlahOrang, 2);

            // Buat booking
            $booking = Booking::create([
                'kode_booking' => $this->generateBookingCode(),
                'nama_pelanggan' => $draft['nama_pelanggan'],
                'no_hp_pelanggan' => $draft['no_hp_pelanggan'],
                'email_pelanggan' => $draft['email_pelanggan'] ?? null,
                'tanggal_booking' => now()->toDateString(),
                'status_booking' => BookingStatus::PENDING->value,
                'total_harga' => $totalHarga,
            ]);

            // Buat booking detail
            BookingDetail::create([
                'id_booking' => $booking->id_booking,
                'id_room' => $room->id_room,
                'tanggal_sesi' => $tanggalSesi,
                'jam_mulai' => $jamMulai,
                'jam_selesai' => $jamSelesai,
                'jam_blok_selesai' => $jamBlokSelesai,
                'jumlah_orang' => $jumlahOrang,
                'harga_satuan' => $hargaSatuan,
                'harga' => $totalHarga,
            ]);

            return ['success' => true, 'message' => 'Booking berhasil dibuat', 'booking' => $booking];
        });
    }

    /**
     * Ambil slot yang tersedia untuk studio dan tanggal tertentu (PRD 7.1.2).
     * Mengembalikan JSON slot kosong berdasarkan durasi sesi foto & jeda blok antar booking.
     */
    public function getAvailableSlots(int $roomId, string $date): array
    {
        $room = Room::where('id_room', $roomId)
            ->where('status', RoomStatus::AKTIF)
            ->first();

        if (!$room || $room->isPhotoBooth()) {
            return [];
        }

        $today = now()->toDateString();
        $maxDate = now()->addDays(90)->toDateString();
        if ($date < $today || $date > $maxDate) {
            return [];
        }

        $sessionDuration = $room->sessionDurationMenit();
        $slotInterval = $room->slotIntervalMenit();
        $blockingDuration = $room->blockingDurationMenit();

        // Slot booking yang sudah ada (pending/confirmed)
        $bookedSlots = $this->activeDayBookingsQuery($roomId, $date)
            ->get(['jam_mulai', 'jam_selesai', 'jam_blok_selesai']);

        // Generate slot sesuai jam slot cabang (bawaan 08:00 - 21:00) dan interval jeda booking
        [$slotStartStr, $slotEndStr] = $this->resolveSlotBounds($room);

        $slots = [];
        $start = Carbon::createFromFormat('H:i', $slotStartStr);
        $end = Carbon::createFromFormat('H:i', $slotEndStr);
        $nowTime = now()->format('H:i');

        while ($start->copy()->addMinutes($blockingDuration)->lte($end)) {
            $slotStart = $start->format('H:i');
            $slotSessionEnd = $start->copy()->addMinutes($sessionDuration)->format('H:i');
            $slotBlockEnd = $start->copy()->addMinutes($blockingDuration)->format('H:i');

            $isAvailable = !($date === $today && $slotStart <= $nowTime)
                && !$this->hasTimeConflict($bookedSlots, $slotStart, $slotBlockEnd);

            $slots[] = [
                'jam_mulai' => $slotStart,
                'jam_selesai' => $slotSessionEnd,
                'jam_blok_selesai' => $slotBlockEnd,
                'available' => $isAvailable,
            ];

            $start->addMinutes($slotInterval);
        }

        return $slots;
    }

    /**
     * Kembalikan batas awal dan akhir slot jadwal cabang dalam format [HH:MM, HH:MM].
     *
     * @return array{0: string, 1: string}
     */
    private function resolveSlotBounds(Room $room): array
    {
        $branch = $room->branchModel();
        $slotStartStr = preg_match('/^\d{2}:\d{2}$/', (string) $branch?->jam_slot_mulai) ? $branch->jam_slot_mulai : '08:00';
        $slotEndStr = preg_match('/^\d{2}:\d{2}$/', (string) $branch?->jam_slot_selesai) ? $branch->jam_slot_selesai : '21:00';

        $start = Carbon::createFromFormat('H:i', $slotStartStr);
        $end = Carbon::createFromFormat('H:i', $slotEndStr);
        if ($end->lte($start)) {
            return ['08:00', '21:00'];
        }

        return [$slotStartStr, $slotEndStr];
    }

    /**
     * Cek ketersediaan satu rentang blok slot tertentu (PRD 7.1.5).
     */
    public function checkSlotAvailability(int $roomId, string $date, string $jamMulai, string $jamBlokSelesai): bool
    {
        $bookedSlots = $this->activeDayBookingsQuery($roomId, $date)
            ->get(['jam_mulai', 'jam_selesai', 'jam_blok_selesai']);

        return !$this->hasTimeConflict($bookedSlots, substr($jamMulai, 0, 5), substr($jamBlokSelesai, 0, 5));
    }

    /**
     * Query detail booking aktif (Pending/Confirmed) pada satu studio dan tanggal sesi tertentu.
     */
    private function activeDayBookingsQuery(int $roomId, string $date)
    {
        return BookingDetail::where('id_room', $roomId)
            ->whereDate('tanggal_sesi', $date)
            ->whereHas('booking', function ($q) {
                $q->whereIn('status_booking', [
                    BookingStatus::PENDING->value,
                    BookingStatus::CONFIRMED->value,
                ]);
            });
    }

    /**
     * Periksa apakah rentang waktu [start, blockEnd) bertumpukan dengan daftar detail booking yang ada.
     */
    private function hasTimeConflict(iterable $bookedDetails, string $start, string $blockEnd): bool
    {
        foreach ($bookedDetails as $booked) {
            $existingStart = substr((string) $booked->jam_mulai, 0, 5);
            $existingBlockEnd = substr((string) $booked->effectiveBlockEnd(), 0, 5);

            if ($existingStart < $blockEnd && $existingBlockEnd > $start) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ambil booking by kode.
     */
    public function getBookingByCode(string $code): ?Booking
    {
        return Booking::with(['details.room', 'payments'])
            ->where('kode_booking', $code)
            ->first();
    }

    /**
     * Daftar semua booking (admin) dengan filter status, pencarian, dan rentang tanggal sesi.
     */
    public function getAllBookings(int $perPage = 15, ?string $status = null, array $filters = []): LengthAwarePaginator
    {
        $query = Booking::with(['details.room', 'payments']);

        $activeStatus = $status ?? ($filters['status'] ?? null);
        if (!empty($activeStatus)) {
            $query->where('status_booking', $activeStatus);
        }

        if (!empty($filters['q'])) {
            $search = trim((string) $filters['q']);
            $query->where(function ($q) use ($search) {
                $q->where('kode_booking', 'like', "%{$search}%")
                    ->orWhere('nama_pelanggan', 'like', "%{$search}%")
                    ->orWhere('no_hp_pelanggan', 'like', "%{$search}%");
            });
        }

        if (!empty($filters['tanggal_dari']) || !empty($filters['tanggal_sampai'])) {
            $dari = $filters['tanggal_dari'] ?? null;
            $sampai = $filters['tanggal_sampai'] ?? null;

            $query->whereHas('details', function ($q) use ($dari, $sampai) {
                if ($dari) {
                    $q->whereDate('tanggal_sesi', '>=', $dari);
                }
                if ($sampai) {
                    $q->whereDate('tanggal_sesi', '<=', $sampai);
                }
            });
        }

        return $query->orderBy('created_at', 'desc')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Update status booking oleh admin (Keputusan #5):
     * pending → cancelled
     * confirmed → done | cancelled
     * confirmed hanya lewat verifikasi pembayaran (bukan di sini).
     */
    public function updateBookingStatus(Booking $booking, BookingStatus $newStatus): array
    {
        $allowed = match ($booking->status_booking) {
            BookingStatus::PENDING => [BookingStatus::CANCELLED],
            BookingStatus::CONFIRMED => [BookingStatus::DONE, BookingStatus::CANCELLED],
            default => [],
        };

        if (!in_array($newStatus, $allowed)) {
            return ['success' => false, 'message' => 'Perubahan status tidak diizinkan'];
        }

        $booking->update(['status_booking' => $newStatus->value]);

        if (in_array($newStatus, [BookingStatus::CONFIRMED, BookingStatus::DONE], true)
            && empty($booking->raw_drive_folder_id)
            && $this->drive()->isConfigured()
        ) {
            try {
                $this->drive()->ensureBookingRawFolder($booking);
            } catch (\Throwable $e) {
                Log::warning('Gagal membuat folder raw bertingkat Google Drive saat perubahan status booking.', [
                    'id_booking' => $booking->id_booking,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return ['success' => true, 'message' => 'Status booking berhasil diubah'];
    }

    /**
     * Buat atau ambil folder raw bertingkat Google Drive untuk satu booking secara eksplisit.
     *
     * @return array{success: bool, message: string, folder_id?: string}
     */
    public function ensureBookingRawFolder(Booking $booking): array
    {
        if (!$this->drive()->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Google Drive belum terhubung. Hubungkan OAuth 2.0 di menu Pengaturan terlebih dahulu.',
            ];
        }

        try {
            $folder = $this->drive()->ensureBookingRawFolder($booking);
            return [
                'success' => true,
                'message' => 'Folder foto mentah (private) berhasil disiapkan di Google Drive.',
                'folder_id' => $folder['folder_id'],
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Gagal menyiapkan folder raw Google Drive: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Konfirmasi booking (dipanggil dari PaymentService setelah verifikasi).
     */
    public function confirmBooking(Booking $booking): void
    {
        $booking->update(['status_booking' => BookingStatus::CONFIRMED->value]);
    }
}