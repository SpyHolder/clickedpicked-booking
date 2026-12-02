<?php

namespace App\Jobs;

use App\Contracts\DriveStorage;
use App\Models\EditedPhoto;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class UploadToDriveJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 180];

    public function __construct(
        public int $editedPhotoId,
        public string $localPrivatePath,
    ) {}

    public function handle(DriveStorage $driveStorage): void
    {
        $photo = EditedPhoto::with('request')->find($this->editedPhotoId);
        if (!$photo || !$photo->request) {
            Storage::disk('private')->delete($this->localPrivatePath);
            return;
        }

        // Lewati jika sudah punya file ID Google Drive yang valid
        if (!empty($photo->drive_file_id) && !str_starts_with($photo->drive_file_id, 'local:')) {
            Storage::disk('private')->delete($this->localPrivatePath);
            return;
        }

        if (!$driveStorage->isConfigured()) {
            throw new RuntimeException('Koneksi Google Drive belum dikonfigurasi.');
        }

        $folder = $driveStorage->ensureRequestFolder($photo->request);
        $uploaded = $driveStorage->uploadFile(
            $folder['folder_id'],
            'private',
            $this->localPrivatePath,
            $photo->nama_file,
            $photo->mime_type ?: 'application/octet-stream'
        );

        $photo->update([
            'drive_file_id' => $uploaded['file_id'],
            'drive_url' => $uploaded['file_url'],
            'uploaded_at' => now(),
        ]);

        Storage::disk('private')->delete($this->localPrivatePath);
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('UploadToDriveJob gagal mengunggah foto ke Google Drive.', [
            'edited_photo_id' => $this->editedPhotoId,
            'local_private_path' => $this->localPrivatePath,
            'error' => $exception->getMessage(),
        ]);

        $photo = EditedPhoto::find($this->editedPhotoId);
        if ($photo && empty($photo->drive_file_id)) {
            $photo->update([
                'drive_url' => 'failed:' . $this->localPrivatePath,
            ]);
        }
    }
}
