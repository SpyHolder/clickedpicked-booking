<?php

namespace App\Services;

use App\Contracts\DriveStorage;
use App\Contracts\WhatsappGateway;
use App\Enums\BookingStatus;
use App\Enums\DeliveryStatus;
use App\Enums\EditStatus;
use App\Enums\RequestSource;
use App\Enums\RoomStatus;
use App\Jobs\UploadToDriveJob;
use App\Models\Booking;
use App\Models\BookingDetail;
use App\Models\EditedPhoto;
use App\Models\EditRequestItem;
use App\Models\EditStatusLog;
use App\Models\Frame;
use App\Models\PhotoDelivery;
use App\Models\PhotoEditRequest;
use App\Models\Room;
use App\Utils\PhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\QueueManager;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PhotoEditService
{
    public function __construct(
        private ?DriveStorage $driveStorage = null,
        private ?WhatsappGateway $whatsappGateway = null,
    ) {}

    private function drive(): DriveStorage
    {
        return $this->driveStorage ??= app(DriveStorage::class);
    }

    private function whatsapp(): WhatsappGateway
    {
        return $this->whatsappGateway ??= app(WhatsappGateway::class);
    }
    /**
     * Generate kode request: ED-XXXXXXXX (8 karakter dari base-32).
     * PRD 4.3.
     */
    public function generateRequestCode(): string
    {
        $chars = '0123456789ABCDEFGHJKLMNPQRSTUV';

        do {
            $code = 'ED-';
            for ($i = 0; $i < 8; $i++) {
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }
        } while (PhotoEditRequest::where('kode_request', $code)->exists());

        return $code;
    }

    /**
     * Samarkan nomor WA untuk tampilan status publik (misal: 62812****7890).
     * PRD 6.4 & 10.
     */
    public function maskPhoneNumber(string $phone): string
    {
        $clean = trim($phone);
        $len = strlen($clean);

        if ($len <= 7) {
            return substr($clean, 0, 2) . '****';
        }

        $prefix = substr($clean, 0, 5);
        $suffix = substr($clean, -4);
        $maskedLength = max(4, $len - 9);

        return $prefix . str_repeat('*', $maskedLength) . $suffix;
    }

    /**
     * Cari sesi booking yang cocok di studio tersebut (PRD 7.3).
     * Jendela waktu: dari jam_mulai sesi sampai 24 jam setelah jam_selesai.
     * Hanya booking berstatus confirmed atau done. Jika ada beberapa, ambil sesi terbaru.
     */
    public function matchBooking(int $roomId, string $normalizedPhone, ?Carbon $now = null): ?BookingDetail
    {
        $now = $now ?? now();

        $candidates = BookingDetail::with('booking')
            ->where('id_room', $roomId)
            ->whereHas('booking', function ($query) use ($normalizedPhone) {
                $query->where('no_hp_pelanggan', $normalizedPhone)
                    ->whereIn('status_booking', [
                        BookingStatus::CONFIRMED->value,
                        BookingStatus::DONE->value,
                    ]);
            })
            ->orderByDesc('tanggal_sesi')
            ->orderByDesc('jam_mulai')
            ->get();

        foreach ($candidates as $detail) {
            [$startTime, $blockEnd] = $this->detailScheduledBounds($detail);
            $inScheduleWindow = $now->betweenIncluded(
                $startTime->copy()->subMinutes(10),
                $blockEnd->copy()->addHours(24)
            );
            $recentlyMarkedDone = $detail->booking?->status_booking === BookingStatus::DONE
                && $detail->booking->updated_at?->betweenIncluded($now->copy()->subHours(24), $now->copy()->addMinutes(5));

            if ($inScheduleWindow || $recentlyMarkedDone) {
                return $detail;
            }
        }

        return null;
    }

    /**
     * Cari sesi booking aktif / baru selesai hari ini (atau baru ditandai Selesai oleh admin dalam 60 menit terakhir)
     * di studio tertentu untuk auto-prefill form QR. Hanya mengisi jika sesi terbaru belum mengirim request edit foto.
     */
    public function findCurrentSessionForQrPrefill(Room $room, ?Carbon $now = null): ?BookingDetail
    {
        if ($room->status !== RoomStatus::AKTIF) {
            return null;
        }

        $now = $now ?? now();
        $today = $now->toDateString();
        $recentCutoff = $now->copy()->subMinutes(60);

        $candidates = BookingDetail::with('booking')
            ->where('id_room', $room->id_room)
            ->where(function ($query) use ($today, $recentCutoff) {
                $query->whereDate('tanggal_sesi', $today)
                    ->whereHas('booking', function ($q) {
                        $q->whereIn('status_booking', [
                            BookingStatus::CONFIRMED->value,
                            BookingStatus::DONE->value,
                        ]);
                    })
                    ->orWhereHas('booking', function ($q) use ($recentCutoff) {
                        $q->where('status_booking', BookingStatus::DONE->value)
                            ->where('updated_at', '>=', $recentCutoff);
                    });
            })
            ->get();

        $latestActiveDetail = null;
        $latestTimestamp = -1;

        foreach ($candidates as $detail) {
            [$startTime, $blockEnd] = $this->detailScheduledBounds($detail);
            $inScheduleWindow = $now->betweenIncluded(
                $startTime->copy()->subMinutes(10),
                $blockEnd->copy()->addMinutes(60)
            );
            $doneUpdatedAt = $detail->booking?->updated_at;
            $recentlyMarkedDone = $detail->booking?->status_booking === BookingStatus::DONE
                && $doneUpdatedAt
                && $doneUpdatedAt->betweenIncluded($recentCutoff, $now->copy()->addMinutes(5));

            if (!$inScheduleWindow && !$recentlyMarkedDone) {
                continue;
            }

            $activityTimestamp = $inScheduleWindow
                ? $startTime->getTimestamp()
                : $doneUpdatedAt->getTimestamp();

            if ($recentlyMarkedDone && $inScheduleWindow) {
                $activityTimestamp = max($activityTimestamp, $doneUpdatedAt->getTimestamp());
            }

            if ($activityTimestamp >= $latestTimestamp) {
                $latestTimestamp = $activityTimestamp;
                $latestActiveDetail = $detail;
            }
        }

        if (!$latestActiveDetail) {
            return null;
        }

        $alreadySubmitted = $latestActiveDetail->photoEditRequests()
            ->where('status_edit', '!=', EditStatus::DITOLAK->value)
            ->exists();

        return $alreadySubmitted ? null : $latestActiveDetail;
    }

    /**
     * Hitung Carbon awal sesi & akhir blok jeda dari satu record BookingDetail.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function detailScheduledBounds(BookingDetail $detail): array
    {
        $dateStr = $detail->tanggal_sesi instanceof Carbon
            ? $detail->tanggal_sesi->format('Y-m-d')
            : substr((string) $detail->tanggal_sesi, 0, 10);

        $start = Carbon::parse($dateStr . ' ' . substr((string) $detail->jam_mulai, 0, 5));
        $blockEnd = Carbon::parse($dateStr . ' ' . substr((string) $detail->effectiveBlockEnd(), 0, 5));

        return [$start, $blockEnd];
    }

    /**
     * Buat request edit foto dari form QR pelanggan (PRD 7.3).
     */
    public function createFromQr(Room $room, array $data): PhotoEditRequest
    {
        $normalizedPhone = PhoneNormalizer::normalize($data['nomor_wa']);
        $matchedDetail = $this->matchBooking($room->id_room, $normalizedPhone);

        $jenisLayanan = $data['jenis_layanan'] ?? 'foto_frame';
        $idFrame = ($jenisLayanan === 'foto_frame' && !empty($data['id_frame'])) ? (int) $data['id_frame'] : null;
        $jumlahSlot = !empty($data['jumlah_slot']) ? (int) $data['jumlah_slot'] : null;

        if ($idFrame && !$jumlahSlot) {
            $frame = Frame::find($idFrame);
            $jumlahSlot = $frame?->jumlah_slot;
        }

        if (!$jumlahSlot && !empty($data['items'])) {
            $jumlahSlot = count($data['items']);
        }

        return DB::transaction(function () use ($room, $data, $normalizedPhone, $matchedDetail, $jenisLayanan, $idFrame, $jumlahSlot) {
            $editRequest = PhotoEditRequest::create([
                'kode_request' => $this->generateRequestCode(),
                'id_room' => $room->id_room,
                'id_booking' => $matchedDetail?->id_booking,
                'id_detail' => $matchedDetail?->id_detail,
                'jenis_layanan' => $jenisLayanan,
                'id_frame' => $idFrame,
                'jumlah_slot' => $jumlahSlot,
                'sumber' => RequestSource::QR->value,
                'nama_pelanggan' => $data['nama_pelanggan'],
                'nomor_wa' => $normalizedPhone,
                'perlu_dicek' => $matchedDetail === null,
                'persetujuan_data' => true,
                'persetujuan_at' => now(),
                'status_edit' => EditStatus::MENUNGGU_VERIFIKASI->value,
                'catatan' => $data['catatan'] ?? null,
            ]);

            $this->saveRequestItems($editRequest->id_request, $data['items'] ?? []);

            EditStatusLog::create([
                'id_request' => $editRequest->id_request,
                'changed_by' => null,
                'status_lama' => 'baru',
                'status_baru' => EditStatus::MENUNGGU_VERIFIKASI->value,
                'changed_at' => now(),
            ]);

            return $editRequest->load(['room', 'frame', 'items', 'booking', 'detail']);
        });
    }

    /**
     * Buat request edit foto secara manual oleh Admin (PRD 7.3 poin 5).
     */
    public function createFromAdmin(int $adminId, array $data): PhotoEditRequest
    {
        $normalizedPhone = PhoneNormalizer::normalize($data['nomor_wa']);
        $idBooking = null;
        $idDetail = null;
        $idRoom = (int) $data['id_room'];

        if (!empty($data['kode_booking'])) {
            $booking = Booking::with('details')
                ->where('kode_booking', strtoupper(trim($data['kode_booking'])))
                ->first();

            if ($booking) {
                $idBooking = $booking->id_booking;
                $detail = $booking->details->first();
                if ($detail) {
                    $idDetail = $detail->id_detail;
                    $idRoom = $detail->id_room;
                }
            }
        } else {
            $matchedDetail = $this->matchBooking($idRoom, $normalizedPhone);
            if ($matchedDetail) {
                $idBooking = $matchedDetail->id_booking;
                $idDetail = $matchedDetail->id_detail;
            }
        }

        $jenisLayanan = $data['jenis_layanan'] ?? 'foto_frame';
        $idFrame = ($jenisLayanan === 'foto_frame' && !empty($data['id_frame'])) ? (int) $data['id_frame'] : null;
        $jumlahSlot = !empty($data['jumlah_slot']) ? (int) $data['jumlah_slot'] : null;

        if ($idFrame && !$jumlahSlot) {
            $frame = Frame::find($idFrame);
            $jumlahSlot = $frame?->jumlah_slot;
        }

        if (!$jumlahSlot && !empty($data['items'])) {
            $jumlahSlot = count($data['items']);
        }

        return DB::transaction(function () use ($adminId, $data, $normalizedPhone, $idRoom, $idBooking, $idDetail, $jenisLayanan, $idFrame, $jumlahSlot) {
            $editRequest = PhotoEditRequest::create([
                'kode_request' => $this->generateRequestCode(),
                'id_room' => $idRoom,
                'id_booking' => $idBooking,
                'id_detail' => $idDetail,
                'jenis_layanan' => $jenisLayanan,
                'id_frame' => $idFrame,
                'jumlah_slot' => $jumlahSlot,
                'sumber' => RequestSource::ADMIN->value,
                'created_by' => $adminId,
                'nama_pelanggan' => $data['nama_pelanggan'],
                'nomor_wa' => $normalizedPhone,
                'perlu_dicek' => $idBooking === null,
                'persetujuan_data' => true,
                'persetujuan_at' => now(),
                'status_edit' => EditStatus::MENUNGGU_VERIFIKASI->value,
                'catatan' => $data['catatan'] ?? null,
            ]);

            $this->saveRequestItems($editRequest->id_request, $data['items'] ?? []);

            EditStatusLog::create([
                'id_request' => $editRequest->id_request,
                'changed_by' => $adminId,
                'status_lama' => 'baru',
                'status_baru' => EditStatus::MENUNGGU_VERIFIKASI->value,
                'changed_at' => now(),
            ]);

            return $editRequest->load(['room', 'frame', 'items', 'booking', 'detail']);
        });
    }

    /**
     * Simpan daftar foto/instruksi edit ke tabel edit_request_items.
     */
    private function saveRequestItems(int $requestId, array $items): void
    {
        foreach ($items as $item) {
            $namaFile = trim((string) ($item['nama_file'] ?? ''));
            if ($namaFile === '') {
                continue;
            }

            EditRequestItem::create([
                'id_request' => $requestId,
                'nama_file' => $namaFile,
                'drive_file_id' => !empty($item['drive_file_id']) ? trim((string) $item['drive_file_id']) : null,
                'instruksi_edit' => !empty($item['instruksi_edit']) ? trim((string) $item['instruksi_edit']) : null,
            ]);
        }
    }

    /**
     * Upload foto hasil edit oleh Admin (mendukung kategori 'foto_frame' & 'custom_frame').
     * Menggunakan penyimpanan publik lokal secara otomatis sebagai fallback apabila Google Drive belum dikonfigurasi.
     */
    public function uploadEditedPhotos(PhotoEditRequest $editRequest, array $files, string $kategoriHasil = 'foto_frame', ?int $idItem = null): array
    {
        if (!in_array($editRequest->status_edit, [EditStatus::DIPROSES, EditStatus::SELESAI, EditStatus::DIKIRIM], true)) {
            return [
                'success' => false,
                'message' => 'Foto hasil edit hanya dapat diunggah saat request berstatus Diproses atau Selesai.',
            ];
        }

        $savedCount = 0;
        $useDrive = $this->drive()->isConfigured();
        $jobsToDispatch = [];
        $folder = ($useDrive ? 'temp-edited/' : 'edited-photos/') . $editRequest->kode_request;

        DB::transaction(function () use ($editRequest, $files, $kategoriHasil, $idItem, $folder, $useDrive, &$savedCount, &$jobsToDispatch) {
            foreach ($files as $file) {
                if (!$file instanceof UploadedFile || !$file->isValid()) {
                    continue;
                }

                $originalName = $file->getClientOriginalName();
                $safeName = time() . '_' . Str::lower(Str::random(4)) . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName);

                if ($useDrive) {
                    $storedPath = $file->storeAs($folder, $safeName, 'private');
                    if (!$storedPath) {
                        continue;
                    }

                    $photo = EditedPhoto::create([
                        'id_request' => $editRequest->id_request,
                        'id_item' => $idItem ?: null,
                        'kategori_hasil' => in_array($kategoriHasil, ['foto_frame', 'custom_frame'], true) ? $kategoriHasil : 'foto_frame',
                        'nama_file' => $originalName,
                        'drive_file_id' => null,
                        'drive_url' => 'temp:' . $storedPath,
                        'mime_type' => $file->getClientMimeType(),
                        'ukuran_file' => $file->getSize(),
                        'uploaded_at' => null,
                    ]);

                    $jobsToDispatch[] = [$photo->id_photo, $storedPath];
                } else {
                    $storedPath = $file->storeAs($folder, $safeName, 'public');
                    if (!$storedPath) {
                        continue;
                    }

                    EditedPhoto::create([
                        'id_request' => $editRequest->id_request,
                        'id_item' => $idItem ?: null,
                        'kategori_hasil' => in_array($kategoriHasil, ['foto_frame', 'custom_frame'], true) ? $kategoriHasil : 'foto_frame',
                        'nama_file' => $originalName,
                        'drive_file_id' => 'local:' . $storedPath,
                        'drive_url' => asset('storage/' . $storedPath),
                        'mime_type' => $file->getClientMimeType(),
                        'ukuran_file' => $file->getSize(),
                        'uploaded_at' => now(),
                    ]);
                }

                $savedCount++;
            }

            if ($useDrive && $savedCount > 0 && str_starts_with((string) $editRequest->drive_folder_id, 'local-folder:')) {
                $editRequest->update([
                    'drive_folder_id' => null,
                    'drive_folder_url' => null,
                ]);
            } elseif (!$useDrive && $savedCount > 0 && empty($editRequest->drive_folder_url)) {
                $editRequest->update([
                    'drive_folder_id' => 'local-folder:' . $editRequest->kode_request,
                    'drive_folder_url' => route('edit-foto.status', $editRequest->kode_request),
                ]);
            }
        });

        if ($savedCount === 0) {
            return [
                'success' => false,
                'message' => 'Tidak ada file foto valid yang berhasil diunggah.',
            ];
        }

        foreach ($jobsToDispatch as [$photoId, $localPath]) {
            UploadToDriveJob::dispatch($photoId, $localPath);
        }

        return [
            'success' => true,
            'message' => $useDrive
                ? "{$savedCount} file diterima dan sedang diunggah ke Google Drive."
                : "{$savedCount} file hasil edit berhasil diunggah.",
        ];
    }

    /**
     * Pindahkan foto yang sebelumnya tersimpan di disk lokal server ke antrean upload Google Drive.
     */
    public function syncLocalPhotosToDrive(PhotoEditRequest $editRequest): array
    {
        if (!$this->drive()->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Google Drive belum terhubung. Hubungkan terlebih dahulu di menu Pengaturan.',
            ];
        }

        $localPhotos = $editRequest->editedPhotos()
            ->where('drive_file_id', 'like', 'local:%')
            ->get();

        if ($localPhotos->isEmpty()) {
            return [
                'success' => false,
                'message' => 'Tidak ada foto lokal yang perlu dikirim ke Google Drive.',
            ];
        }

        $jobsToDispatch = [];
        $migratedCount = 0;

        DB::transaction(function () use ($editRequest, $localPhotos, &$jobsToDispatch, &$migratedCount) {
            if (str_starts_with((string) $editRequest->drive_folder_id, 'local-folder:')) {
                $editRequest->update([
                    'drive_folder_id' => null,
                    'drive_folder_url' => null,
                ]);
            }

            foreach ($localPhotos as $photo) {
                $publicPath = substr((string) $photo->drive_file_id, 6);
                if (!Storage::disk('public')->exists($publicPath)) {
                    continue;
                }

                $safeName = time() . '_' . Str::lower(Str::random(4)) . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $photo->nama_file);
                $tempPath = 'temp-edited/' . $editRequest->kode_request . '/' . $safeName;

                Storage::disk('private')->put($tempPath, Storage::disk('public')->get($publicPath));
                Storage::disk('public')->delete($publicPath);

                $photo->update([
                    'drive_file_id' => null,
                    'drive_url' => 'temp:' . $tempPath,
                    'uploaded_at' => null,
                ]);

                $jobsToDispatch[] = [$photo->id_photo, $tempPath];
                $migratedCount++;
            }
        });

        if ($migratedCount === 0) {
            return [
                'success' => false,
                'message' => 'Berkas foto lokal tidak ditemukan di penyimpanan server.',
            ];
        }

        foreach ($jobsToDispatch as [$photoId, $tempPath]) {
            UploadToDriveJob::dispatch($photoId, $tempPath);
        }

        return [
            'success' => true,
            'message' => "{$migratedCount} foto lokal dipindahkan ke antrean unggahan Google Drive.",
        ];
    }

    /**
     * Ulangi unggahan foto ke Google Drive yang gagal atau tertunda.
     */
    public function retryPhotoUpload(PhotoEditRequest $editRequest, int $photoId): array
    {
        $photo = EditedPhoto::where('id_request', $editRequest->id_request)
            ->where('id_photo', $photoId)
            ->first();

        if (!$photo) {
            return [
                'success' => false,
                'message' => 'File foto tidak ditemukan.',
            ];
        }

        if (!$this->drive()->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Google Drive belum terhubung. Hubungkan terlebih dahulu di menu Pengaturan.',
            ];
        }

        if (!empty($photo->drive_file_id) && !str_starts_with($photo->drive_file_id, 'local:')) {
            return [
                'success' => true,
                'message' => 'File ini sudah tersimpan di Google Drive.',
            ];
        }

        $url = (string) ($photo->drive_url ?? '');
        $localPath = match (true) {
            str_starts_with($url, 'failed:') => substr($url, 7),
            str_starts_with($url, 'temp:') => substr($url, 5),
            default => null,
        };

        if (!$localPath || !Storage::disk('private')->exists($localPath)) {
            return [
                'success' => false,
                'message' => 'File sementara di server sudah tidak tersedia. Hapus entri ini lalu unggah ulang foto.',
            ];
        }

        $photo->update([
            'drive_url' => 'temp:' . $localPath,
        ]);

        UploadToDriveJob::dispatch($photo->id_photo, $localPath);

        return [
            'success' => true,
            'message' => "Mengulang unggahan {$photo->nama_file} ke Google Drive.",
        ];
    }

    /**
     * Fallback otomatis untuk antrean database saat worker background (`queue:work`) tidak aktif.
     * Memberi jeda $graceSeconds agar worker aktif tetap diprioritaskan lebih dulu.
     */
    public function processPendingUploadsIfQueueStalled(PhotoEditRequest $editRequest, int $graceSeconds = 4, int $maxUploads = 2): void
    {
        if (config('queue.default') !== 'database'
            || !(Queue::getFacadeRoot() instanceof QueueManager)
            || !$this->drive()->isConfigured()
            || !$this->hasUploadingPhotos($editRequest)
        ) {
            return;
        }

        Cache::lock('drive-stalled-queue-fallback', 30)->get(function () use ($editRequest, $graceSeconds, $maxUploads) {
            if (DB::table('jobs')->whereNotNull('reserved_at')->exists()) {
                return;
            }

            $jobsRan = $this->runStalledDatabaseQueueJobs($editRequest, $graceSeconds, $maxUploads);

            if ($jobsRan === 0 && $this->hasUploadingPhotos($editRequest)) {
                $this->processOrphanedTempPhotos($editRequest, max($graceSeconds, 10), $maxUploads);
            }
        });
    }

    private function hasUploadingPhotos(PhotoEditRequest $editRequest): bool
    {
        return $editRequest->editedPhotos()
            ->where(fn ($q) => $q->whereNull('drive_file_id')->orWhere('drive_file_id', ''))
            ->where('drive_url', 'like', 'temp:%')
            ->exists();
    }

    private function runStalledDatabaseQueueJobs(PhotoEditRequest $editRequest, int $graceSeconds, int $maxUploads): int
    {
        $worker = app('queue.worker');
        $options = new WorkerOptions(
            name: 'web-fallback',
            backoff: 10,
            memory: 256,
            timeout: 60,
            sleep: 0,
            maxTries: 3,
        );

        $startedAt = microtime(true);
        $jobsRan = 0;
        $uploadsHandled = 0;

        for ($i = 0; $i < 15; $i++) {
            if (!$this->hasUploadingPhotos($editRequest)
                || $uploadsHandled >= $maxUploads
                || (microtime(true) - $startedAt) >= 10.0
                || DB::table('jobs')->whereNotNull('reserved_at')->exists()
            ) {
                break;
            }

            $hasReadyStalledJob = DB::table('jobs')
                ->where('queue', 'default')
                ->whereNull('reserved_at')
                ->where('available_at', '<=', now()->timestamp - $graceSeconds)
                ->exists();

            if (!$hasReadyStalledJob) {
                break;
            }

            $beforePending = EditedPhoto::whereNull('drive_file_id')
                ->where('drive_url', 'like', 'temp:%')
                ->count();

            $worker->runNextJob('database', 'default', $options);
            $jobsRan++;

            $afterPending = EditedPhoto::whereNull('drive_file_id')
                ->where('drive_url', 'like', 'temp:%')
                ->count();

            if ($afterPending < $beforePending) {
                $uploadsHandled++;
            }
        }

        return $jobsRan;
    }

    private function processOrphanedTempPhotos(PhotoEditRequest $editRequest, int $orphanAgeSeconds, int $maxUploads): void
    {
        if (DB::table('jobs')->where('payload', 'like', '%UploadToDriveJob%')->exists()) {
            return;
        }

        $orphans = $editRequest->editedPhotos()
            ->where(fn ($q) => $q->whereNull('drive_file_id')->orWhere('drive_file_id', ''))
            ->where('drive_url', 'like', 'temp:%')
            ->where('updated_at', '<=', now()->subSeconds($orphanAgeSeconds))
            ->orderBy('id_photo')
            ->limit($maxUploads)
            ->get();

        foreach ($orphans as $photo) {
            $localPath = substr((string) $photo->drive_url, 5);
            if ($localPath === '' || !Storage::disk('private')->exists($localPath)) {
                $photo->update(['drive_url' => 'failed:' . $localPath]);
                continue;
            }

            $job = new UploadToDriveJob($photo->id_photo, $localPath);
            try {
                $job->handle($this->drive());
            } catch (\Throwable $e) {
                $job->failed($e);
            }
        }
    }

    /**
     * Hapus satu file hasil edit yang sudah diunggah.
     */
    public function deleteEditedPhoto(PhotoEditRequest $editRequest, int $photoId): array
    {
        $photo = EditedPhoto::where('id_request', $editRequest->id_request)
            ->where('id_photo', $photoId)
            ->first();

        if (!$photo) {
            return [
                'success' => false,
                'message' => 'File foto tidak ditemukan.',
            ];
        }

        if ($photo->drive_file_id && str_starts_with($photo->drive_file_id, 'local:')) {
            $localPath = substr($photo->drive_file_id, 6);
            Storage::disk('public')->delete($localPath);
        } elseif (!empty($photo->drive_file_id) && $this->drive()->isConfigured()) {
            try {
                $this->drive()->deleteFile($photo->drive_file_id);
            } catch (\Throwable $e) {
                Log::warning('Gagal menghapus file dari Google Drive saat penghapusan entri.', [
                    'id_photo' => $photo->id_photo,
                    'drive_file_id' => $photo->drive_file_id,
                    'error' => $e->getMessage(),
                ]);
            }
        } elseif (is_string($photo->drive_url)) {
            if (str_starts_with($photo->drive_url, 'temp:')) {
                Storage::disk('private')->delete(substr($photo->drive_url, 5));
            } elseif (str_starts_with($photo->drive_url, 'failed:')) {
                Storage::disk('private')->delete(substr($photo->drive_url, 7));
            }
        }

        $photo->delete();

        return [
            'success' => true,
            'message' => 'File hasil edit berhasil dihapus.',
        ];
    }

    /**
     * Simpan / perbarui link folder Google Drive secara manual oleh Admin.
     */
    public function updateDriveLink(PhotoEditRequest $editRequest, ?string $driveUrl): array
    {
        $cleanUrl = trim((string) $driveUrl);

        $editRequest->update([
            'drive_folder_url' => $cleanUrl !== '' ? $cleanUrl : null,
            'drive_folder_id' => $cleanUrl !== '' ? ($editRequest->drive_folder_id ?: 'manual-drive-link') : null,
        ]);

        return [
            'success' => true,
            'message' => 'Tautan Google Drive berhasil diperbarui.',
        ];
    }

    /**
     * Catat pengiriman WhatsApp & ubah status menjadi Dikirim (PRD 7.5).
     */
    public function sendWhatsAppDelivery(PhotoEditRequest $editRequest, int $adminId, string $pesan): array
    {
        if (!in_array($editRequest->status_edit, [EditStatus::SELESAI, EditStatus::DIKIRIM], true)) {
            return [
                'success' => false,
                'message' => 'Pengiriman WhatsApp hanya dapat dilakukan setelah request ditandai Selesai.',
            ];
        }

        $oldStatus = $editRequest->status_edit;
        $cleanMessage = trim($pesan);
        $waDirectUrl = 'https://wa.me/' . preg_replace('/[^0-9]/', '', $editRequest->nomor_wa) . '?text=' . rawurlencode($cleanMessage);

        $waGateway = $this->whatsapp();
        $usedWaha = $waGateway->isConfigured();
        $externalId = null;
        $responseBody = null;

        if ($usedWaha) {
            $sendResult = $waGateway->sendText($editRequest->nomor_wa, $cleanMessage);

            if (! $sendResult['success']) {
                PhotoDelivery::create([
                    'id_request' => $editRequest->id_request,
                    'id_admin' => $adminId,
                    'metode' => 'waha',
                    'recipient_phone' => $editRequest->nomor_wa,
                    'pesan' => $cleanMessage,
                    'status_pengiriman' => DeliveryStatus::FAILED->value,
                    'error_message' => $sendResult['error'] ?? 'Gagal mengirim melalui WAHA.',
                    'response_api' => $sendResult['response_body'] ?? null,
                ]);

                return [
                    'success' => false,
                    'sent_via' => 'failed',
                    'message' => 'WAHA gagal mengirim pesan: ' . ($sendResult['error'] ?? 'Server tidak merespons') . '. Gunakan tombol WhatsApp manual di atas.',
                    'wa_url' => $waDirectUrl,
                ];
            }

            $externalId = $sendResult['external_message_id'] ?? null;
            $responseBody = $sendResult['response_body'] ?? null;
        }

        DB::transaction(function () use ($editRequest, $adminId, $cleanMessage, $oldStatus, $usedWaha, $externalId, $responseBody) {
            PhotoDelivery::create([
                'id_request' => $editRequest->id_request,
                'id_admin' => $adminId,
                'metode' => $usedWaha ? 'waha' : 'wa',
                'recipient_phone' => $editRequest->nomor_wa,
                'pesan' => $cleanMessage,
                'status_pengiriman' => DeliveryStatus::SENT->value,
                'external_message_id' => $externalId,
                'response_api' => $responseBody,
                'sent_at' => now(),
            ]);

            if ($oldStatus !== EditStatus::DIKIRIM) {
                $editRequest->update([
                    'status_edit' => EditStatus::DIKIRIM->value,
                ]);

                EditStatusLog::create([
                    'id_request' => $editRequest->id_request,
                    'changed_by' => $adminId,
                    'status_lama' => $oldStatus->value,
                    'status_baru' => EditStatus::DIKIRIM->value,
                    'changed_at' => now(),
                ]);
            }
        });

        return [
            'success' => true,
            'sent_via' => $usedWaha ? 'waha' : 'manual',
            'message' => $usedWaha
                ? 'Pesan WhatsApp berhasil dikirim via WAHA dan status diperbarui menjadi Terkirim.'
                : 'Pengiriman WhatsApp berhasil dicatat dan status diperbarui menjadi Terkirim.',
            'wa_url' => $usedWaha ? null : $waDirectUrl,
        ];
    }

    /**
     * Koreksi data pelanggan saat status masih menunggu_verifikasi (PRD 7.4 / 8.2).
     */
    public function updateCustomerData(PhotoEditRequest $editRequest, array $data): array
    {
        if ($editRequest->status_edit !== EditStatus::MENUNGGU_VERIFIKASI) {
            return [
                'success' => false,
                'message' => 'Data hanya dapat dikoreksi saat status masih Menunggu Verifikasi.',
            ];
        }

        $normalizedPhone = PhoneNormalizer::normalize($data['nomor_wa']);
        $idBooking = $editRequest->id_booking;
        $idDetail = $editRequest->id_detail;
        $perluDicek = $editRequest->perlu_dicek;

        if (array_key_exists('kode_booking', $data)) {
            $kodeBooking = strtoupper(trim((string) $data['kode_booking']));
            if ($kodeBooking !== '') {
                $booking = Booking::with('details')->where('kode_booking', $kodeBooking)->first();
                if (!$booking) {
                    return [
                        'success' => false,
                        'message' => 'Kode booking tidak ditemukan.',
                    ];
                }
                $idBooking = $booking->id_booking;
                $idDetail = $booking->details->first()?->id_detail;
                $perluDicek = false;
            } else {
                $idBooking = null;
                $idDetail = null;
            }
        }

        $editRequest->update([
            'nama_pelanggan' => $data['nama_pelanggan'],
            'nomor_wa' => $normalizedPhone,
            'catatan' => $data['catatan'] ?? $editRequest->catatan,
            'id_booking' => $idBooking,
            'id_detail' => $idDetail,
            'perlu_dicek' => isset($data['mark_checked']) ? false : $perluDicek,
        ]);

        return [
            'success' => true,
            'message' => 'Data permintaan edit berhasil diperbarui.',
        ];
    }

    /**
     * Terima request: menunggu_verifikasi -> pending (PRD 7.5).
     */
    public function acceptRequest(PhotoEditRequest $editRequest, int $adminId): array
    {
        $currentStatus = $editRequest->status_edit;
        if (!$currentStatus->canTransitionTo(EditStatus::PENDING)) {
            return [
                'success' => false,
                'message' => "Transisi status dari {$currentStatus->label()} ke Antre tidak diizinkan.",
            ];
        }

        DB::transaction(function () use ($editRequest, $adminId, $currentStatus) {
            $editRequest->update([
                'status_edit' => EditStatus::PENDING->value,
                'verified_by' => $adminId,
                'verified_at' => now(),
                'perlu_dicek' => false,
            ]);

            EditStatusLog::create([
                'id_request' => $editRequest->id_request,
                'changed_by' => $adminId,
                'status_lama' => $currentStatus->value,
                'status_baru' => EditStatus::PENDING->value,
                'changed_at' => now(),
            ]);
        });

        return [
            'success' => true,
            'message' => 'Request berhasil diverifikasi dan masuk antrian.',
        ];
    }

    /**
     * Tolak request: menunggu_verifikasi / pending -> ditolak (PRD 7.5).
     */
    public function rejectRequest(PhotoEditRequest $editRequest, int $adminId, string $alasan): array
    {
        $currentStatus = $editRequest->status_edit;
        if (!$currentStatus->canTransitionTo(EditStatus::DITOLAK)) {
            return [
                'success' => false,
                'message' => "Request berstatus {$currentStatus->label()} tidak dapat ditolak.",
            ];
        }

        DB::transaction(function () use ($editRequest, $adminId, $alasan, $currentStatus) {
            $editRequest->update([
                'status_edit' => EditStatus::DITOLAK->value,
                'alasan_penolakan' => trim($alasan),
                'verified_by' => $editRequest->verified_by ?? $adminId,
                'verified_at' => $editRequest->verified_at ?? now(),
            ]);

            EditStatusLog::create([
                'id_request' => $editRequest->id_request,
                'changed_by' => $adminId,
                'status_lama' => $currentStatus->value,
                'status_baru' => EditStatus::DITOLAK->value,
                'changed_at' => now(),
            ]);
        });

        return [
            'success' => true,
            'message' => 'Request edit foto telah ditolak.',
        ];
    }

    /**
     * Ambil request secara atomik: pending -> diproses (PRD 7.5).
     */
    public function claimRequest(int $requestId, int $adminId): array
    {
        $result = DB::transaction(function () use ($requestId, $adminId) {
            $affected = PhotoEditRequest::where('id_request', $requestId)
                ->where('status_edit', EditStatus::PENDING->value)
                ->update([
                    'status_edit' => EditStatus::DIPROSES->value,
                    'handled_by' => $adminId,
                    'updated_at' => now(),
                ]);

            if ($affected !== 1) {
                return [
                    'success' => false,
                    'message' => 'Request ini sudah diambil oleh admin lain atau statusnya sudah berubah.',
                ];
            }

            EditStatusLog::create([
                'id_request' => $requestId,
                'changed_by' => $adminId,
                'status_lama' => EditStatus::PENDING->value,
                'status_baru' => EditStatus::DIPROSES->value,
                'changed_at' => now(),
            ]);

            return [
                'success' => true,
                'message' => 'Request berhasil diambil dan sedang diproses.',
            ];
        });

        if (!empty($result['success'])) {
            $claimed = PhotoEditRequest::find($requestId);
            if ($claimed) {
                $this->ensureEditedFolderSafely($claimed);
            }
        }

        return $result;
    }

    /**
     * Buat subfolder hasil edit di Google Drive secara aman tanpa membatalkan klaim jika Drive bermasalah sementara.
     */
    private function ensureEditedFolderSafely(PhotoEditRequest $editRequest): void
    {
        $folderId = (string) ($editRequest->drive_folder_id ?? '');
        if (($folderId !== '' && !str_starts_with($folderId, 'local-folder:')) || !$this->drive()->isConfigured()) {
            return;
        }

        try {
            $this->drive()->ensureRequestFolder($editRequest);
        } catch (\Throwable $e) {
            Log::warning('Gagal membuat subfolder Google Drive saat klaim request edit foto.', [
                'id_request' => $editRequest->id_request,
                'kode_request' => $editRequest->kode_request,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Tandai selesai: diproses -> selesai (PRD 7.5).
     * Syarat: minimal 1 foto hasil sudah terunggah (atau link Drive sudah diisi).
     */
    public function completeRequest(PhotoEditRequest $editRequest, int $adminId): array
    {
        $currentStatus = $editRequest->status_edit;
        if (!$currentStatus->canTransitionTo(EditStatus::SELESAI)) {
            return [
                'success' => false,
                'message' => "Transisi dari {$currentStatus->label()} ke Selesai tidak sah.",
            ];
        }

        $uploadedCount = $editRequest->editedPhotos()
            ->whereNotNull('drive_file_id')
            ->where('drive_file_id', '!=', '')
            ->count();

        if ($uploadedCount < 1 && empty($editRequest->drive_folder_url)) {
            return [
                'success' => false,
                'message' => 'Minimal satu foto hasil edit harus sudah diunggah sebelum menandai selesai.',
            ];
        }

        DB::transaction(function () use ($editRequest, $adminId, $currentStatus) {
            $editRequest->update([
                'status_edit' => EditStatus::SELESAI->value,
                'completed_at' => now(),
            ]);

            EditStatusLog::create([
                'id_request' => $editRequest->id_request,
                'changed_by' => $adminId,
                'status_lama' => $currentStatus->value,
                'status_baru' => EditStatus::SELESAI->value,
                'changed_at' => now(),
            ]);
        });

        return [
            'success' => true,
            'message' => 'Request ditandai selesai dan siap dikirim ke WhatsApp pelanggan.',
        ];
    }

    /**
     * Buka kembali request untuk revisi secara atomik: dikirim -> diproses (PRD 7.5).
     */
    public function reopenRequest(int $requestId, int $adminId): array
    {
        return DB::transaction(function () use ($requestId, $adminId) {
            $affected = PhotoEditRequest::where('id_request', $requestId)
                ->where('status_edit', EditStatus::DIKIRIM->value)
                ->update([
                    'status_edit' => EditStatus::DIPROSES->value,
                    'handled_by' => $adminId,
                    'updated_at' => now(),
                ]);

            if ($affected !== 1) {
                return [
                    'success' => false,
                    'message' => 'Request hanya dapat dibuka kembali dari status Terkirim.',
                ];
            }

            EditStatusLog::create([
                'id_request' => $requestId,
                'changed_by' => $adminId,
                'status_lama' => EditStatus::DIKIRIM->value,
                'status_baru' => EditStatus::DIPROSES->value,
                'changed_at' => now(),
            ]);

            return [
                'success' => true,
                'message' => 'Request berhasil dibuka kembali untuk revisi (status kembali ke Diproses).',
            ];
        });
    }

    /**
     * Ambil request berdasarkan kode (publik / admin).
     */
    public function getByCode(string $kode): ?PhotoEditRequest
    {
        return PhotoEditRequest::with([
            'room',
            'frame',
            'items',
            'editedPhotos',
            'statusLogs' => fn ($q) => $q->orderBy('changed_at'),
        ])
            ->where('kode_request', strtoupper(trim($kode)))
            ->first();
    }

    /**
     * Daftar request untuk admin dengan filter lengkap (PRD 7.4 FE).
     */
    public function getAdminRequests(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = PhotoEditRequest::with(['room', 'frame', 'handler', 'booking'])
            ->orderByDesc('created_at');

        if (!empty($filters['status'])) {
            $query->where('status_edit', $filters['status']);
        }

        if (!empty($filters['id_room'])) {
            $query->where('id_room', $filters['id_room']);
        }

        if (!empty($filters['sumber'])) {
            $query->where('sumber', $filters['sumber']);
        }

        if (!empty($filters['tanggal_dari'])) {
            $query->whereDate('created_at', '>=', $filters['tanggal_dari']);
        }

        if (!empty($filters['tanggal_sampai'])) {
            $query->whereDate('created_at', '<=', $filters['tanggal_sampai']);
        }

        if (!empty($filters['q'])) {
            $search = trim($filters['q']);
            $query->where(function ($q) use ($search) {
                $q->where('kode_request', 'like', "%{$search}%")
                    ->orWhere('nama_pelanggan', 'like', "%{$search}%")
                    ->orWhere('nomor_wa', 'like', "%{$search}%");
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }
}
