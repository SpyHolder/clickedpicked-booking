<?php

namespace App\Http\Controllers;

use App\Contracts\DriveStorage;
use App\Enums\BookingStatus;
use App\Http\Requests\BookingStep1Request;
use App\Http\Requests\BookingStep2Request;
use App\Models\Booking;
use App\Services\BookingService;
use App\Services\RoomService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function __construct(
        private BookingService $bookingService,
        private RoomService $roomService,
    ) {}

    // ==================== PUBLIC: Wizard ====================

    /**
     * Langkah 1: form data diri dan pilih ruangan studio.
     */
    public function showWizard(): View
    {
        return view('booking.wizard', [
            'rooms' => $this->roomService->getBookableRooms(),
            'pendingUnpaidBooking' => $this->resolveSessionUnpaidBooking(),
        ]);
    }

    /**
     * Proses langkah 1: simpan ke session (PRD 7.1.1).
     */
    public function processStep1(BookingStep1Request $request): RedirectResponse
    {
        $validated = $request->validated();

        session([
            'booking_draft' => [
                'nama_pelanggan' => $validated['nama_pelanggan'],
                'no_hp_pelanggan' => $validated['no_hp_pelanggan'],
                'email_pelanggan' => $validated['email_pelanggan'] ?? null,
                'id_room' => (int) $validated['id_room'],
                'submission_token' => (string) Str::uuid(),
            ],
        ]);

        return redirect()->route('booking.step2');
    }

    /**
     * Langkah 2: pilih slot waktu & jumlah peserta.
     * Jika baru selesai mengunci jadwal (unpaid booking aktif), arahkan langsung ke langkah pembayaran.
     */
    public function showStep2(): View|RedirectResponse
    {
        $draft = session('booking_draft');

        if (!$draft || empty($draft['id_room'])) {
            if ($unpaid = $this->resolveSessionUnpaidBooking()) {
                return redirect()->route('booking.payment', $unpaid->kode_booking)
                    ->with('info', 'Jadwal Anda sudah dikunci. Silakan unggah bukti pembayaran.');
            }

            return redirect()->route('booking.wizard')
                ->with('error', 'Silakan lengkapi data diri dan pilih studio terlebih dahulu.');
        }

        if (empty($draft['submission_token'])) {
            $draft['submission_token'] = (string) Str::uuid();
            session(['booking_draft' => $draft]);
        }

        $room = $this->roomService->getActiveRoomById((int) $draft['id_room']);
        if (!$room || $room->isPhotoBooth()) {
            session()->forget('booking_draft');
            return redirect()->route('booking.wizard')
                ->with('error', 'Studio yang dipilih tidak tersedia.');
        }

        return view('booking.step2', [
            'draft' => $draft,
            'room' => $room,
        ]);
    }

    /**
     * JSON slot kosong (PRD 8.1: GET /booking/slots).
     */
    public function getAvailableSlots(Request $request): JsonResponse
    {
        $roomId = $request->query('id_room');
        $date = $request->query('tanggal_sesi');

        if (!$roomId || !$date) {
            return response()->json(['success' => false, 'message' => 'Parameter tidak lengkap'], 400);
        }

        $slots = $this->bookingService->getAvailableSlots((int) $roomId, (string) $date);

        return response()->json(['success' => true, 'data' => $slots]);
    }

    /**
     * Proses langkah 2: kunci slot dan buat booking secara idempoten (tahan double-submit).
     */
    public function processStep2(BookingStep2Request $request): RedirectResponse
    {
        $draft = session('booking_draft');
        $token = trim((string) ($request->input('draft_token') ?: ($draft['submission_token'] ?? '')));

        if ($token !== '' && ($completedKode = session("booking_completed.{$token}"))) {
            return redirect()->route('booking.payment', $completedKode);
        }

        if ($token !== '') {
            return Cache::lock('booking-step2:' . sha1($token), 10)->block(5, function () use ($request, $token) {
                if ($completedKode = session("booking_completed.{$token}")) {
                    return redirect()->route('booking.payment', $completedKode);
                }

                return $this->executeStep2Lock(session('booking_draft'), $request->validated(), $token);
            });
        }

        return $this->executeStep2Lock($draft, $request->validated(), '');
    }

    private function executeStep2Lock(?array $draft, array $validated, string $token): RedirectResponse
    {
        if (!$draft || empty($draft['id_room'])) {
            if ($unpaid = $this->resolveSessionUnpaidBooking()) {
                return redirect()->route('booking.payment', $unpaid->kode_booking)
                    ->with('info', 'Jadwal Anda sudah dikunci. Silakan unggah bukti pembayaran.');
            }

            return redirect()->route('booking.wizard')
                ->with('error', 'Sesi pemesanan telah berakhir. Silakan isi data pemesan kembali.');
        }

        $result = $this->bookingService->lockSlotAndCreateBooking($draft, $validated);

        if (!$result['success']) {
            return redirect()->route('booking.step2')
                ->with('error', $result['message'])
                ->withInput();
        }

        $kode = $result['booking']->kode_booking;
        if ($token !== '') {
            session(["booking_completed.{$token}" => $kode]);
        }
        session(['last_unpaid_booking_kode' => $kode]);

        // Hapus draft session (PRD 7.1.3)
        session()->forget('booking_draft');

        return redirect()->route('booking.payment', $kode);
    }

    private function resolveSessionUnpaidBooking(): ?Booking
    {
        $kode = trim((string) session('last_unpaid_booking_kode', ''));
        if ($kode === '') {
            return null;
        }

        $booking = Booking::where('kode_booking', $kode)
            ->where('status_booking', BookingStatus::PENDING->value)
            ->whereDoesntHave('payments')
            ->first();

        if (!$booking) {
            session()->forget('last_unpaid_booking_kode');
            return null;
        }

        return $booking;
    }

    /**
     * Langkah 3: tampilkan QRIS dan total harga (PRD 7.2).
     */
    public function showPayment(string $kode): View|RedirectResponse
    {
        $booking = $this->bookingService->getBookingByCode($kode);

        if (!$booking) {
            abort(404, 'Booking tidak ditemukan');
        }

        if ($booking->status_booking !== BookingStatus::PENDING) {
            return redirect()->route('booking.status', $kode)
                ->with('info', 'Booking ini sudah diproses');
        }

        return view('booking.payment', [
            'booking' => $booking,
        ]);
    }

    /**
     * Langkah 4: tampil kode booking (PRD 8.1).
     */
    public function showConfirmation(string $kode): View
    {
        $booking = $this->bookingService->getBookingByCode($kode);

        if (!$booking) {
            abort(404, 'Booking tidak ditemukan');
        }

        return view('booking.confirmation', [
            'booking' => $booking,
        ]);
    }

    /**
     * Status booking (PRD 8.1).
     */
    public function showStatus(string $kode): View
    {
        $booking = $this->bookingService->getBookingByCode($kode);

        if (!$booking) {
            abort(404, 'Booking tidak ditemukan');
        }

        return view('booking.status', [
            'booking' => $booking,
        ]);
    }

    /**
     * Cek status: satu form, satu kolom kode (PRD 8.1).
     */
    public function showCheckStatus(): View
    {
        return view('check-status');
    }

    /**
     * Proses cek status: redirect ke status booking (BK-) atau edit foto (ED-).
     */
    public function processCheckStatus(Request $request): RedirectResponse
    {
        $kode = $request->validate([
            'kode' => 'required|string|max:50',
        ], [
            'kode.required' => 'Kode wajib diisi',
        ])['kode'];

        $kode = strtoupper(trim($kode));

        if (str_starts_with($kode, 'BK-')) {
            return redirect()->route('booking.status', $kode);
        }

        if (str_starts_with($kode, 'ED-')) {
            // Akan aktif di BE-3
            return redirect()->route('edit-foto.status', $kode);
        }

        return back()->with('error', 'Format kode tidak dikenali. Gunakan kode BK-xxx atau ED-xxx.');
    }

    // ==================== ADMIN ====================

    /**
     * Daftar booking (admin).
     */
    public function adminIndex(Request $request): View
    {
        $filters = $request->only(['status', 'q', 'tanggal_dari', 'tanggal_sampai']);
        $status = $filters['status'] ?? null;

        return view('admin.booking.index', [
            'bookings' => $this->bookingService->getAllBookings(status: $status, filters: $filters),
            'currentStatus' => $status,
            'filters' => $filters,
        ]);
    }

    /**
     * Detail booking (admin).
     */
    public function adminShow(int $booking): View
    {
        $bookingModel = \App\Models\Booking::with(['details.room', 'payments.verifier'])
            ->find($booking);

        if (!$bookingModel) {
            abort(404, 'Booking tidak ditemukan');
        }

        $drive = app(DriveStorage::class);
        $driveConfigured = $drive->isConfigured();
        $rawPhotoCount = null;
        if ($driveConfigured && !empty($bookingModel->raw_drive_folder_id)) {
            try {
                $rawPhotoCount = count($drive->listFolderImages((string) $bookingModel->raw_drive_folder_id));
            } catch (\Throwable) {
                $rawPhotoCount = null;
            }
        }

        return view('admin.booking.show', [
            'booking' => $bookingModel,
            'driveConfigured' => $driveConfigured,
            'rawPhotoCount' => $rawPhotoCount,
        ]);
    }

    /**
     * Buat / siapkan folder raw private bertingkat di Google Drive untuk booking ini.
     */
    public function createRawFolder(int $booking): RedirectResponse
    {
        $bookingModel = \App\Models\Booking::find($booking);
        if (!$bookingModel) {
            return back()->with('error', 'Booking tidak ditemukan');
        }

        $result = $this->bookingService->ensureBookingRawFolder($bookingModel);

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Update status booking oleh admin (Keputusan #5).
     */
    public function updateStatus(int $booking, Request $request): RedirectResponse
    {
        $bookingModel = \App\Models\Booking::find($booking);

        if (!$bookingModel) {
            return back()->with('error', 'Booking tidak ditemukan');
        }

        $newStatus = BookingStatus::tryFrom($request->input('status'));
        if (!$newStatus) {
            return back()->with('error', 'Status tidak valid');
        }

        $result = $this->bookingService->updateBookingStatus($bookingModel, $newStatus);

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }
}