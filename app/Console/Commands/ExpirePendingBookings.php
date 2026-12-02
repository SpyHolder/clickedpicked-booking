<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use Illuminate\Console\Command;

class ExpirePendingBookings extends Command
{
    /**
     * Signature dan opsi perintah kedaluwarsa booking pending.
     */
    protected $signature = 'bookings:expire-pending {--hours=6 : Batas jam booking pending belum dibayar}';

    protected $description = 'Membatalkan otomatis booking pending yang melewati batas waktu pembayaran agar slot jadwal kembali tersedia.';

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $cutoff = now()->subHours($hours);

        $expiredCount = Booking::where('status_booking', BookingStatus::PENDING->value)
            ->where('created_at', '<=', $cutoff)
            ->whereDoesntHave('payments', function ($query) {
                $query->whereIn('status_pembayaran', [
                    PaymentStatus::PENDING->value,
                    PaymentStatus::PAID->value,
                ]);
            })
            ->update([
                'status_booking' => BookingStatus::CANCELLED->value,
                'updated_at' => now(),
            ]);

        $this->info("{$expiredCount} booking pending kedaluwarsa dibatalkan.");

        return self::SUCCESS;
    }
}
