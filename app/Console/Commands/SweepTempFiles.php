<?php

namespace App\Console\Commands;

use App\Models\Payment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class SweepTempFiles extends Command
{
    /**
     * Signature perintah pembersihan file sementara dan yatim.
     */
    protected $signature = 'files:sweep-temp {--hours=24 : Batas umur file sementara dalam jam}';

    protected $description = 'Menghapus file sementara dan file bukti yatim yang lebih lama dari batas waktu.';

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $cutoffTimestamp = now()->subHours($hours)->getTimestamp();
        $deletedCount = 0;

        // 1. Bersihkan direktori sementara (temp / tmp) pada disk private dan public
        foreach (['private', 'public'] as $diskName) {
            $disk = Storage::disk($diskName);
            foreach (['temp', 'tmp', 'temp-edited'] as $dir) {
                if (!$disk->exists($dir)) {
                    continue;
                }

                foreach ($disk->allFiles($dir) as $filePath) {
                    if ($disk->lastModified($filePath) <= $cutoffTimestamp && $disk->delete($filePath)) {
                        $deletedCount++;
                    }
                }
            }
        }

        // 2. Bersihkan berkas bukti pembayaran yatim di disk private yang tidak terdaftar di tabel payments
        $privateDisk = Storage::disk('private');
        if ($privateDisk->exists('payment-proofs')) {
            $referencedProofs = Payment::whereNotNull('bukti_pembayaran')
                ->pluck('bukti_pembayaran')
                ->flip()
                ->all();

            foreach ($privateDisk->allFiles('payment-proofs') as $filePath) {
                if (isset($referencedProofs[$filePath])) {
                    continue;
                }

                if ($privateDisk->lastModified($filePath) <= $cutoffTimestamp && $privateDisk->delete($filePath)) {
                    $deletedCount++;
                }
            }
        }

        $this->info("{$deletedCount} file sementara/yatim berhasil dibersihkan.");

        return self::SUCCESS;
    }
}
