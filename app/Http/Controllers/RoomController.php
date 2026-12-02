<?php

namespace App\Http\Controllers;

use App\Http\Requests\RoomRequest;
use App\Models\Branch;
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
            'branches' => Branch::activeDisplayList(),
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
            'branch' => $roomModel->branchModel(),
        ]);
    }

    // ==================== ADMIN ====================

    /**
     * Daftar semua studio (admin, termasuk nonaktif).
     */
    public function adminIndex(Request $request): View
    {
        $allRooms = $this->roomService->getAllRoomsAdmin();
        $branches = Branch::allOrderedSafely();
        $allowedCodes = $branches->pluck('kode_cabang')->all();
        $defaultTab = $allowedCodes[0] ?? 'batu_lima';
        $activeTab = $request->query('tab', $defaultTab);

        $roomsByBranch = [];
        foreach ($branches as $b) {
            $roomsByBranch[$b->kode_cabang] = $allRooms->filter(function ($r) use ($b) {
                return (int) $r->id_branch === (int) $b->id_branch || $r->cabang === $b->kode_cabang;
            })->values();
        }

        return view('admin.studio.index', [
            'rooms' => $allRooms,
            'branches' => $branches,
            'roomsByBranch' => $roomsByBranch,
            'activeTab' => in_array($activeTab, $allowedCodes, true) ? $activeTab : $defaultTab,
        ]);
    }

    /**
     * Form buat studio baru.
     */
    public function create(): View
    {
        return view('admin.studio.create', [
            'branches' => Branch::allOrderedSafely(),
        ]);
    }

    /**
     * Simpan studio baru.
     */
    public function store(RoomRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $room = $this->roomService->createRoom($validated);

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store("studio/{$room->id_room}", 'public');
            $this->roomService->uploadImage($room->id_room, $path, $validated['keterangan'] ?? null);
        }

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
            'branches' => Branch::allOrderedSafely(),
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