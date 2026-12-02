<?php

namespace App\Http\Controllers;

use App\Http\Requests\PackageRequest;
use App\Http\Requests\RoomRequest;
use App\Services\QrCodeService;
use App\Services\RoomService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RoomController extends Controller
{
    public function __construct(
        private RoomService $roomService,
        private QrCodeService $qrCodeService,
    ) {}

    // ==================== PUBLIC ====================

    /**
     * Daftar studio aktif untuk pelanggan.
     */
    public function index(): View
    {
        return view('studio.index', [
            'rooms' => $this->roomService->getActiveRooms(),
        ]);
    }

    /**
     * Detail studio aktif dengan paket.
     */
    public function show(int $room): View
    {
        $roomModel = $this->roomService->getActiveRoomById($room);

        if (!$roomModel) {
            abort(404, 'Studio tidak ditemukan');
        }

        return view('studio.show', [
            'room' => $roomModel,
        ]);
    }

    // ==================== ADMIN ====================

    /**
     * Daftar semua studio (admin, termasuk nonaktif).
     */
    public function adminIndex(Request $request): View
    {
        $allRooms = $this->roomService->getAllRoomsAdmin();
        $batuLimaRooms = $allRooms->filter(fn ($r) => $r->cabang === 'batu_lima' || str_contains(strtolower((string) $r->cabang), 'batu'))->values();
        $merdekaRooms = $allRooms->filter(fn ($r) => $r->cabang === 'jalan_merdeka' || str_contains(strtolower((string) $r->cabang), 'merdeka'))->values();
        $activeTab = $request->query('tab', 'batu_lima');

        return view('admin.studio.index', [
            'rooms' => $allRooms,
            'batuLimaRooms' => $batuLimaRooms,
            'merdekaRooms' => $merdekaRooms,
            'activeTab' => in_array($activeTab, ['batu_lima', 'jalan_merdeka'], true) ? $activeTab : 'batu_lima',
        ]);
    }

    /**
     * Form buat studio baru.
     */
    public function create(): View
    {
        return view('admin.studio.create');
    }

    /**
     * Simpan studio baru.
     */
    public function store(RoomRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $this->roomService->createRoom($validated);

        return redirect()->route('admin.studio.index', ['tab' => $validated['cabang'] ?? 'batu_lima'])
            ->with('success', 'Studio berhasil dibuat');
    }

    /**
     * Form edit studio.
     */
    public function edit(int $room): View
    {
        $roomModel = $this->roomService->getRoomById($room);

        if (!$roomModel) {
            abort(404, 'Studio tidak ditemukan');
        }

        return view('admin.studio.edit', [
            'room' => $roomModel,
        ]);
    }

    /**
     * Update studio.
     */
    public function update(int $room, RoomRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $roomModel = $this->roomService->updateRoom($room, $validated);

        if (!$roomModel) {
            return redirect()->route('admin.studio.index')
                ->with('error', 'Studio tidak ditemukan');
        }

        return redirect()->route('admin.studio.index', ['tab' => $validated['cabang'] ?? 'batu_lima'])
            ->with('success', 'Studio berhasil diperbarui');
    }

    /**
     * Toggle status studio (aktif ↔ nonaktif). PRD: tanpa hapus.
     */
    public function toggleStatus(int $room): RedirectResponse
    {
        $roomModel = $this->roomService->toggleStatus($room);

        if (!$roomModel) {
            return back()->with('error', 'Studio tidak ditemukan');
        }

        $label = $roomModel->status->label();
        return back()->with('success', "Status studio diubah menjadi {$label}");
    }

    // ── Paket ──

    /**
     * Daftar paket per studio (admin).
     */
    public function showPackages(int $room): View
    {
        $roomModel = $this->roomService->getRoomById($room);

        if (!$roomModel) {
            abort(404, 'Studio tidak ditemukan');
        }

        return view('admin.studio.packages', [
            'room' => $roomModel,
            'packages' => $this->roomService->getAllPackages($room),
        ]);
    }

    /**
     * Buat paket baru.
     */
    public function storePackage(int $room, PackageRequest $request): RedirectResponse
    {
        $this->roomService->createPackage($room, $request->validated());

        return redirect()->route('admin.studio.packages', $room)
            ->with('success', 'Paket berhasil dibuat');
    }

    /**
     * Update paket (termasuk toggle is_active).
     */
    public function updatePackage(int $room, int $package, PackageRequest $request): RedirectResponse
    {
        $result = $this->roomService->updatePackage($package, $request->validated());

        if (!$result) {
            return back()->with('error', 'Paket tidak ditemukan');
        }

        return back()->with('success', 'Paket berhasil diperbarui');
    }

    // ── Gambar ──

    /**
     * Upload gambar studio.
     */
    public function uploadImage(int $room, Request $request): RedirectResponse
    {
        $request->validate([
            'image' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
            'keterangan' => 'nullable|string|max:100',
        ], [
            'image.required' => 'Gambar wajib dipilih',
            'image.image' => 'File harus berupa gambar',
            'image.max' => 'Ukuran gambar maksimal 5MB',
        ]);

        $path = $request->file('image')->store("studio/{$room}", 'public');
        $this->roomService->uploadImage($room, $path, $request->input('keterangan'));

        return back()->with('success', 'Gambar berhasil diupload');
    }

    /**
     * Hapus gambar studio.
     */
    public function deleteImage(int $room, int $image): RedirectResponse
    {
        $deleted = $this->roomService->deleteImage($image);

        if (!$deleted) {
            return back()->with('error', 'Gambar tidak ditemukan');
        }

        return back()->with('success', 'Gambar berhasil dihapus');
    }

    /**
     * QR code halaman edit foto studio (PRD 8.2).
     */
    public function showQr(int $room): View
    {
        $roomModel = $this->roomService->getRoomById($room);

        if (!$roomModel) {
            abort(404, 'Studio tidak ditemukan');
        }

        $qrTargetUrl = route('edit-foto.form', $roomModel->id_room);

        return view('admin.studio.qr', [
            'room' => $roomModel,
            'qrTargetUrl' => $qrTargetUrl,
            'qrSvg' => $this->qrCodeService->renderSvg($qrTargetUrl),
        ]);
    }

    /**
     * Unduh berkas QR Code studio dalam format PNG atau SVG.
     */
    public function downloadQr(int $room, Request $request): Response
    {
        $roomModel = $this->roomService->getRoomById($room);

        if (!$roomModel) {
            abort(404, 'Studio tidak ditemukan');
        }

        $format = strtolower((string) $request->query('format', 'png')) === 'svg' ? 'svg' : 'png';
        $qrTargetUrl = route('edit-foto.form', $roomModel->id_room);
        $filename = Str::slug("qr-clicked-picked-{$roomModel->cabang_label}-{$roomModel->nama_room}") . ".{$format}";

        if ($format === 'svg') {
            $content = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $this->qrCodeService->renderSvg($qrTargetUrl);
            $mime = 'image/svg+xml';
        } else {
            $content = $this->qrCodeService->renderPng($qrTargetUrl);
            $mime = 'image/png';
        }

        return response($content, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-store, max-age=0',
        ]);
    }
}