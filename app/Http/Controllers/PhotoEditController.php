<?php

namespace App\Http\Controllers;

use App\Contracts\DriveStorage;
use App\Enums\RoomStatus;
use App\Http\Requests\AdminEditFotoRequest;
use App\Http\Requests\PublicEditFotoRequest;
use App\Models\Booking;
use App\Models\EditRequestItem;
use App\Models\Frame;
use App\Models\PhotoEditRequest;
use App\Models\Room;
use App\Models\Setting;
use App\Services\PhotoEditService;
use App\Utils\PhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class PhotoEditController extends Controller
{
    public function __construct(
        private PhotoEditService $photoEditService,
    ) {}

    // ==================== PUBLIC (Customer QR Flow) ====================

    /**
     * Form edit foto dari QR studio (PRD 8.1: GET /edit-foto/{room}).
     */
    public function showPublicForm(int $room): View
    {
        $roomModel = Room::find($room);

        if (!$roomModel) {
            abort(404, 'Studio tidak ditemukan');
        }

        $frames = Frame::where('is_active', true)
            ->orderBy('jumlah_slot')
            ->orderBy('kode_frame')
            ->get();

        $prefillBooking = $roomModel->status === RoomStatus::AKTIF
            ? $this->photoEditService->findCurrentSessionForQrPrefill($roomModel)
            : null;

        $drive = app(DriveStorage::class);
        $rawFolderId = ($roomModel->status === RoomStatus::AKTIF && $drive->isConfigured())
            ? $drive->getRawFolderId()
            : '';

        $hasRawFolder = $rawFolderId !== '';
        $rawPhotos = $hasRawFolder ? $this->buildSignedRawPhotos($rawFolderId) : [];

        return view('edit-foto.form', [
            'room' => $roomModel,
            'frames' => $frames,
            'isInactive' => $roomModel->status !== RoomStatus::AKTIF,
            'prefillBooking' => $prefillBooking,
            'hasRawFolder' => $hasRawFolder,
            'rawPhotos' => $rawPhotos,
        ]);
    }

    /**
     * Endpoint JSON untuk memuat ulang daftar thumbnail foto mentah dari folder bersama di halaman QR.
     */
    public function refreshRawPhotos(int $room): JsonResponse
    {
        $roomModel = Room::find($room);
        if (!$roomModel || $roomModel->status !== RoomStatus::AKTIF) {
            return response()->json(['success' => false, 'photos' => []], 404);
        }

        $prefillBooking = $this->photoEditService->findCurrentSessionForQrPrefill($roomModel);
        $drive = app(DriveStorage::class);
        $rawFolderId = $drive->isConfigured() ? $drive->getRawFolderId() : '';
        $hasRawFolder = $rawFolderId !== '';

        return response()->json([
            'success' => true,
            'has_session' => $prefillBooking !== null,
            'has_raw_folder' => $hasRawFolder,
            'photos' => $hasRawFolder ? $this->buildSignedRawPhotos($rawFolderId, forceRefresh: true) : [],
        ]);
    }

    /**
     * Proxy thumbnail foto mentah dari folder private Google Drive memakai Signed URL.
     */
    public function streamRawThumbnail(string $fileId): Response
    {
        $drive = app(DriveStorage::class);
        $rawFolderId = $drive->isConfigured() ? $drive->getRawFolderId() : '';

        if ($rawFolderId === '') {
            abort(404);
        }

        $image = $drive->fetchImageThumbnail($fileId, $rawFolderId);

        if (!$image) {
            abort(404);
        }

        return response($image['body'], 200, [
            'Content-Type' => $image['content_type'],
            'Cache-Control' => 'private, max-age=1800',
        ]);
    }

    /**
     * Proxy thumbnail foto mentah pilihan pelanggan untuk Admin Editor.
     */
    public function streamAdminRawItemThumb(int $editRequest, int $item): Response
    {
        [$itemModel, $rawFolderId] = $this->resolveAdminRawItem($editRequest, $item);

        $image = app(DriveStorage::class)->fetchImageThumbnail((string) $itemModel->drive_file_id, $rawFolderId);
        if (!$image) {
            abort(404);
        }

        return response($image['body'], 200, [
            'Content-Type' => $image['content_type'],
            'Cache-Control' => 'private, max-age=1800',
        ]);
    }

    /**
     * Unduh file gambar asli dari folder raw untuk Admin Editor.
     */
    public function downloadAdminRawItem(int $editRequest, int $item): Response
    {
        [$itemModel, $rawFolderId] = $this->resolveAdminRawItem($editRequest, $item);

        $file = app(DriveStorage::class)->downloadFolderFile((string) $itemModel->drive_file_id, $rawFolderId);
        if (!$file) {
            abort(404, 'File foto mentah tidak ditemukan di Google Drive.');
        }

        $safeDownloadName = str_replace(['"', "\r", "\n"], '_', $file['name']);

        return response($file['body'], 200, [
            'Content-Type' => $file['content_type'],
            'Content-Disposition' => 'attachment; filename="' . $safeDownloadName . '"',
        ]);
    }

    /**
     * @return list<array{id: string, name: string, created_at_label: ?string, is_today: bool, thumb_url: string}>
     */
    private function buildSignedRawPhotos(string $rawFolderId, bool $forceRefresh = false): array
    {
        if ($rawFolderId === '') {
            return [];
        }

        $drive = app(DriveStorage::class);
        if (!$drive->isConfigured()) {
            return [];
        }

        try {
            $files = $drive->listFolderImages($rawFolderId, $forceRefresh);
        } catch (\Throwable $e) {
            Log::warning('Gagal mengambil daftar foto mentah dari Google Drive.', [
                'raw_folder_id' => $rawFolderId,
                'error' => $e->getMessage(),
            ]);
            return [];
        }

        $expiresAt = now()->addMinutes(90);
        $todayJakarta = now('Asia/Jakarta')->toDateString();

        return array_map(static function (array $file) use ($expiresAt, $todayJakarta) {
            $createdAtLabel = null;
            $isToday = false;

            if (!empty($file['created_time'])) {
                try {
                    $dt = Carbon::parse($file['created_time'])->timezone('Asia/Jakarta');
                    $isToday = $dt->toDateString() === $todayJakarta;
                    $createdAtLabel = $isToday
                        ? 'Hari ini · ' . $dt->format('H:i')
                        : $dt->translatedFormat('d M') . ' · ' . $dt->format('H:i');
                } catch (\Throwable) {
                    $createdAtLabel = null;
                }
            }

            return [
                'id' => $file['id'],
                'name' => $file['name'],
                'created_at_label' => $createdAtLabel,
                'is_today' => $isToday,
                'thumb_url' => URL::temporarySignedRoute('edit-foto.raw-thumb', $expiresAt, [
                    'fileId' => $file['id'],
                ]),
            ];
        }, $files);
    }

    /**
     * @return array{0: EditRequestItem, 1: string}
     */
    private function resolveAdminRawItem(int $editRequest, int $item): array
    {
        $drive = app(DriveStorage::class);
        $rawFolderId = $drive->isConfigured() ? $drive->getRawFolderId() : '';

        $itemModel = EditRequestItem::where('id_request', $editRequest)
            ->where('id_item', $item)
            ->first();

        if (!$itemModel || empty($itemModel->drive_file_id) || $rawFolderId === '') {
            abort(404);
        }

        return [$itemModel, $rawFolderId];
    }

    /**
     * Simpan request edit foto dari QR studio (PRD 8.1: POST /edit-foto/{room}).
     */
    public function storePublicRequest(int $room, PublicEditFotoRequest $request): RedirectResponse
    {
        $roomModel = Room::find($room);

        if (!$roomModel) {
            abort(404, 'Studio tidak ditemukan');
        }

        if ($roomModel->status !== RoomStatus::AKTIF) {
            return back()->with('error', 'Formulir untuk studio ini sedang tidak tersedia. Silakan hubungi admin.');
        }

        $editRequest = $this->photoEditService->createFromQr($roomModel, $request->validated());

        return redirect()
            ->route('edit-foto.success', $editRequest->kode_request)
            ->with('success', 'Permintaan edit foto berhasil dikirim!');
    }

    /**
     * Halaman sukses setelah kirim form edit foto (PRD FE 6.1).
     */
    public function showSuccess(string $kode): View
    {
        $editRequest = $this->photoEditService->getByCode($kode);

        if (!$editRequest) {
            abort(404, 'Permintaan edit foto tidak ditemukan');
        }

        return view('edit-foto.success', [
            'editRequest' => $editRequest,
        ]);
    }

    /**
     * Halaman status edit foto publik (PRD 8.1: GET /edit-foto/status/{kode}).
     * Nomor WA disamarkan dan tanpa link Google Drive.
     */
    public function showPublicStatus(string $kode): View
    {
        $editRequest = $this->photoEditService->getByCode($kode);

        if (!$editRequest) {
            abort(404, 'Permintaan edit foto tidak ditemukan');
        }

        return view('edit-foto.status', [
            'editRequest' => $editRequest,
            'maskedPhone' => $this->photoEditService->maskPhoneNumber($editRequest->nomor_wa),
        ]);
    }

    // ==================== ADMIN ====================

    /**
     * Daftar antrian request edit foto (PRD 8.2: GET /admin/edit-foto).
     */
    public function adminIndex(Request $request): View
    {
        $filters = $request->only(['status', 'id_room', 'sumber', 'tanggal_dari', 'tanggal_sampai', 'q']);

        return view('admin.edit-foto.index', [
            'requests' => $this->photoEditService->getAdminRequests($filters),
            'rooms' => Room::orderBy('nama_room')->get(),
            'filters' => $filters,
        ]);
    }

    /**
     * Form input request manual oleh admin (PRD 8.2: GET /admin/edit-foto/create).
     */
    public function adminCreate(): View
    {
        return view('admin.edit-foto.create', [
            'rooms' => Room::where('status', RoomStatus::AKTIF)->orderBy('nama_room')->get(),
            'frames' => Frame::where('is_active', true)->orderBy('jumlah_slot')->orderBy('kode_frame')->get(),
        ]);
    }

    /**
     * Lookup booking berdasarkan kode untuk auto-fill form manual admin (PRD FE 7.4).
     */
    public function lookupBooking(Request $request): JsonResponse
    {
        $kode = strtoupper(trim((string) $request->query('kode', '')));
        if ($kode === '') {
            return response()->json(['found' => false]);
        }

        $booking = Booking::with('details')->where('kode_booking', $kode)->first();
        if (!$booking) {
            return response()->json(['found' => false]);
        }

        $firstDetail = $booking->details->first();

        return response()->json([
            'found' => true,
            'nama_pelanggan' => $booking->nama_pelanggan,
            'nomor_wa' => $booking->no_hp_pelanggan,
            'id_room' => $firstDetail?->id_room,
        ]);
    }

    /**
     * Simpan request edit foto manual dari admin (PRD 8.2: POST /admin/edit-foto).
     */
    public function adminStore(AdminEditFotoRequest $request): RedirectResponse
    {
        $adminId = Auth::guard('admin')->id();
        $editRequest = $this->photoEditService->createFromAdmin($adminId, $request->validated());

        return redirect()
            ->route('admin.edit-foto.show', $editRequest->id_request)
            ->with('success', "Request edit foto {$editRequest->kode_request} berhasil dibuat.");
    }

    /**
     * Detail request edit foto untuk admin (PRD 8.2: GET /admin/edit-foto/{editRequest}).
     */
    public function adminShow(int $editRequest): View
    {
        $model = PhotoEditRequest::with([
            'room',
            'frame',
            'booking',
            'detail',
            'items',
            'editedPhotos.item',
            'statusLogs' => fn ($q) => $q->with('admin')->orderByDesc('changed_at'),
            'deliveries' => fn ($q) => $q->with('admin')->orderByDesc('created_at'),
            'creator',
            'verifier',
            'handler',
        ])->find($editRequest);

        if (!$model) {
            abort(404, 'Request edit foto tidak ditemukan');
        }

        $waTemplate = Setting::getValue(
            'wa_template_edit_delivery',
            'Halo {nama}, hasil edit foto & frame Anda ({kode_request}) sudah selesai. Silakan cek & unduh di: {link_drive}'
        );

        $downloadLink = $model->drive_folder_url ?: route('edit-foto.status', $model->kode_request);

        $defaultWaMessage = str_replace(
            ['{nama}', '{kode_request}', '{link_drive}'],
            [$model->nama_pelanggan, $model->kode_request, $downloadLink],
            (string) $waTemplate
        );

        $drive = app(DriveStorage::class);
        $driveConfigured = $drive->isConfigured();

        return view('admin.edit-foto.show', [
            'editRequest' => $model,
            'defaultWaMessage' => $defaultWaMessage,
            'driveConfigured' => $driveConfigured,
            'hasSharedRawFolder' => $driveConfigured && $drive->getRawFolderId() !== '',
        ]);
    }

    /**
     * Koreksi data pelanggan saat status masih menunggu_verifikasi (PRD 8.2).
     */
    public function adminUpdateData(int $editRequest, Request $request): RedirectResponse
    {
        $model = PhotoEditRequest::find($editRequest);
        if (!$model) {
            return back()->with('error', 'Request tidak ditemukan.');
        }

        $validated = $request->validate([
            'nama_pelanggan' => 'required|string|max:100',
            'nomor_wa' => ['required', 'string', function ($attr, $val, $fail) {
                if (!PhoneNormalizer::isValid($val)) {
                    $fail('Format nomor WhatsApp tidak valid.');
                }
            }],
            'kode_booking' => 'nullable|string|max:50',
            'catatan' => 'nullable|string|max:1000',
            'mark_checked' => 'nullable|boolean',
        ], [
            'nama_pelanggan.required' => 'Nama pelanggan wajib diisi.',
            'nomor_wa.required' => 'Nomor WhatsApp wajib diisi.',
        ]);

        $result = $this->photoEditService->updateCustomerData($model, $validated);

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Terima request: menunggu_verifikasi -> pending (PRD 7.5).
     */
    public function accept(int $editRequest): RedirectResponse
    {
        $model = PhotoEditRequest::find($editRequest);
        if (!$model) {
            return back()->with('error', 'Request tidak ditemukan.');
        }

        $result = $this->photoEditService->acceptRequest($model, Auth::guard('admin')->id());
        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Tolak request: menunggu_verifikasi / pending -> ditolak (PRD 7.5).
     */
    public function reject(int $editRequest, Request $request): RedirectResponse
    {
        $model = PhotoEditRequest::find($editRequest);
        if (!$model) {
            return back()->with('error', 'Request tidak ditemukan.');
        }

        $validated = $request->validate([
            'alasan_penolakan' => 'required|string|max:500',
        ], [
            'alasan_penolakan.required' => 'Alasan penolakan wajib diisi.',
            'alasan_penolakan.max' => 'Alasan penolakan maksimal 500 karakter.',
        ]);

        $result = $this->photoEditService->rejectRequest(
            $model,
            Auth::guard('admin')->id(),
            $validated['alasan_penolakan']
        );

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Ambil request secara atomik: pending -> diproses (PRD 7.5).
     */
    public function claim(int $editRequest): RedirectResponse
    {
        $result = $this->photoEditService->claimRequest($editRequest, Auth::guard('admin')->id());
        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Upload file foto hasil edit (Foto + Frame / Custom Frame) oleh Admin.
     */
    public function uploadPhotos(int $editRequest, Request $request): RedirectResponse
    {
        $model = PhotoEditRequest::find($editRequest);
        if (!$model) {
            return back()->with('error', 'Request tidak ditemukan.');
        }

        $validated = $request->validate([
            'photos' => 'required|array|min:1|max:20',
            'photos.*' => 'required|file|mimes:jpg,jpeg,png,webp|max:15360',
            'kategori_hasil' => 'required|string|in:foto_frame,custom_frame',
            'id_item' => 'nullable|integer|exists:edit_request_items,id_item',
        ], [
            'photos.required' => 'Pilih minimal 1 file gambar hasil edit.',
            'photos.*.mimes' => 'Format file harus JPG, PNG, atau WEBP.',
            'photos.*.max' => 'Ukuran file maksimal 15 MB per foto.',
        ]);

        $result = $this->photoEditService->uploadEditedPhotos(
            $model,
            $request->file('photos', []),
            $validated['kategori_hasil'],
            $validated['id_item'] ?? null
        );

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Ulangi unggahan foto ke Google Drive yang gagal atau tertunda.
     */
    public function retryUpload(int $editRequest, int $photo): RedirectResponse
    {
        $model = PhotoEditRequest::find($editRequest);
        if (!$model) {
            return back()->with('error', 'Request tidak ditemukan.');
        }

        $result = $this->photoEditService->retryPhotoUpload($model, $photo);
        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Pindahkan foto yang sebelumnya tersimpan lokal ke Google Drive.
     */
    public function syncToDrive(int $editRequest): RedirectResponse
    {
        $model = PhotoEditRequest::find($editRequest);
        if (!$model) {
            return back()->with('error', 'Request tidak ditemukan.');
        }

        $result = $this->photoEditService->syncLocalPhotosToDrive($model);
        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Kembalikan status unggahan foto edit dalam JSON untuk live polling panel admin.
     */
    public function adminStatus(int $editRequest): JsonResponse
    {
        $model = PhotoEditRequest::with('editedPhotos')->find($editRequest);
        if (!$model) {
            return response()->json(['error' => 'Request tidak ditemukan.'], 404);
        }

        $photos = $model->editedPhotos->map(function ($photo) {
            $fileId = (string) ($photo->drive_file_id ?? '');
            $url = (string) ($photo->drive_url ?? '');

            $state = match (true) {
                $fileId !== '' && !str_starts_with($fileId, 'local:') => 'drive',
                str_starts_with($fileId, 'local:') => 'local',
                str_starts_with($url, 'failed:') => 'failed',
                str_starts_with($url, 'temp:') => 'uploading',
                default => 'unknown',
            };

            return [
                'id_photo' => $photo->id_photo,
                'nama_file' => $photo->nama_file,
                'state' => $state,
                'drive_file_id' => $photo->drive_file_id,
                'drive_url' => $photo->drive_url,
                'uploaded_at' => $photo->uploaded_at?->format('d M Y, H:i'),
            ];
        })->values();

        return response()->json([
            'status_edit' => $model->status_edit->value,
            'drive_folder_url' => $model->drive_folder_url,
            'has_pending' => $photos->contains('state', 'uploading'),
            'photos' => $photos,
        ]);
    }

    /**
     * Hapus file foto hasil edit oleh Admin.
     */
    public function deletePhoto(int $editRequest, int $photo): RedirectResponse
    {
        $model = PhotoEditRequest::find($editRequest);
        if (!$model) {
            return back()->with('error', 'Request tidak ditemukan.');
        }

        $result = $this->photoEditService->deleteEditedPhoto($model, $photo);
        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Perbarui tautan folder Google Drive secara manual.
     */
    public function updateDriveLink(int $editRequest, Request $request): RedirectResponse
    {
        $model = PhotoEditRequest::find($editRequest);
        if (!$model) {
            return back()->with('error', 'Request tidak ditemukan.');
        }

        $validated = $request->validate([
            'drive_folder_url' => 'nullable|url|max:1000',
        ], [
            'drive_folder_url.url' => 'Format URL Google Drive tidak valid.',
        ]);

        $result = $this->photoEditService->updateDriveLink($model, $validated['drive_folder_url'] ?? null);
        return back()->with('success', $result['message']);
    }

    /**
     * Tandai selesai: diproses -> selesai (PRD 7.5).
     */
    public function complete(int $editRequest): RedirectResponse
    {
        $model = PhotoEditRequest::find($editRequest);
        if (!$model) {
            return back()->with('error', 'Request tidak ditemukan.');
        }

        $result = $this->photoEditService->completeRequest($model, Auth::guard('admin')->id());
        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Catat pengiriman WhatsApp & ubah status menjadi Dikirim.
     */
    public function sendWhatsApp(int $editRequest, Request $request): RedirectResponse
    {
        $model = PhotoEditRequest::find($editRequest);
        if (!$model) {
            return back()->with('error', 'Request tidak ditemukan.');
        }

        $validated = $request->validate([
            'pesan' => 'required|string|max:2000',
        ], [
            'pesan.required' => 'Pesan WhatsApp tidak boleh kosong.',
        ]);

        $result = $this->photoEditService->sendWhatsAppDelivery(
            $model,
            Auth::guard('admin')->id(),
            $validated['pesan']
        );

        return back()
            ->with($result['success'] ? 'success' : 'error', $result['message'])
            ->with('wa_redirect_url', $result['wa_url'] ?? null);
    }

    /**
     * Buka kembali request dari dikirim -> diproses (PRD 7.5).
     */
    public function reopen(int $editRequest): RedirectResponse
    {
        $result = $this->photoEditService->reopenRequest($editRequest, Auth::guard('admin')->id());
        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }
}
