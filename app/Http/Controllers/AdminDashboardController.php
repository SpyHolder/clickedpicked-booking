<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\EditStatus;
use App\Models\Booking;
use App\Models\BookingDetail;
use App\Models\Branch;
use App\Models\Frame;
use App\Models\Payment;
use App\Models\PhotoDelivery;
use App\Models\PhotoEditRequest;
use App\Models\Room;
use App\Services\GoogleDriveStorage;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    private const MONTH_SHORT = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    private const DAY_SHORT = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    private const DAY_FULL = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    public function index(): View
    {
        $now = now();
        $todayLabel = self::DAY_FULL[$now->dayOfWeek] . ', ' . $now->day . ' ' . self::MONTH_SHORT[$now->month] . ' ' . $now->year;

        $summary = [
            'revenue' => 0.0,
            'confirmed_count' => 0,
            'booking_total' => 0,
            'sessions_today' => 0,
            'payment_pending' => 0,
            'edit_active' => 0,
            'edit_waiting' => 0,
            'edit_processing' => 0,
            'edit_ready' => 0,
            'edit_sent' => 0,
            'edit_total' => 0,
            'delivery_failed' => 0,
            'rooms_active' => 0,
            'rooms_total' => 0,
            'branches_active' => 0,
            'frames_active' => 0,
        ];

        $bookingBreakdown = [];
        $weeklyActivity = [];
        $upcomingSessions = collect();
        $actionItems = collect();
        $recentBookings = collect();
        $branches = collect();
        $driveStatus = ['configured' => false, 'email' => null];

        $this->fillBookingStats($summary, $bookingBreakdown, $recentBookings, $now);
        $this->fillSessionStats($summary, $upcomingSessions, $now);
        $this->fillEditStats($summary, $actionItems);
        $this->fillInfrastructureStats($summary, $branches, $driveStatus);
        $weeklyActivity = $this->buildWeeklyActivity($now);
        $actionItems = $actionItems->sortBy('waktu')->take(6)->values();

        return view('admin.dashboard', [
            'todayLabel' => $todayLabel,
            'summary' => $summary,
            'bookingBreakdown' => $bookingBreakdown,
            'weeklyActivity' => $weeklyActivity,
            'upcomingSessions' => $upcomingSessions,
            'actionItems' => $actionItems,
            'recentBookings' => $recentBookings,
            'branches' => $branches,
            'driveStatus' => $driveStatus,
        ]);
    }

    /**
     * Kumpulkan statistik booking, omzet terkonfirmasi, dan transaksi terbaru.
     */
    private function fillBookingStats(array &$summary, array &$breakdown, Collection &$recentBookings, Carbon $now): void
    {
        if (! Schema::hasTable('bookings')) {
            return;
        }

        $counts = Booking::selectRaw('status_booking, COUNT(*) as total')
            ->groupBy('status_booking')
            ->pluck('total', 'status_booking');

        $confirmed = (int) ($counts[BookingStatus::CONFIRMED->value] ?? 0);
        $done = (int) ($counts[BookingStatus::DONE->value] ?? 0);
        $pending = (int) ($counts[BookingStatus::PENDING->value] ?? 0);
        $cancelled = (int) ($counts[BookingStatus::CANCELLED->value] ?? 0);
        $total = $confirmed + $done + $pending + $cancelled;

        $summary['booking_total'] = $total;
        $summary['confirmed_count'] = $confirmed + $done;
        $summary['revenue'] = (float) Booking::whereIn('status_booking', [
            BookingStatus::CONFIRMED->value,
            BookingStatus::DONE->value,
        ])->sum('total_harga');

        $breakdown = [
            ['label' => 'Dikonfirmasi', 'count' => $confirmed, 'color' => 'bg-emerald-600', 'dot' => 'bg-emerald-600'],
            ['label' => 'Selesai', 'count' => $done, 'color' => 'bg-[#172033]', 'dot' => 'bg-[#172033]'],
            ['label' => 'Menunggu', 'count' => $pending, 'color' => 'bg-amber-500', 'dot' => 'bg-amber-500'],
            ['label' => 'Dibatalkan', 'count' => $cancelled, 'color' => 'bg-red-400', 'dot' => 'bg-red-400'],
        ];

        $recentBookings = Booking::withCount('details')
            ->latest('id_booking')
            ->take(5)
            ->get();
    }

    /**
     * Kumpulkan jumlah sesi hari ini, antrian verifikasi bayar, dan jadwal sesi terdekat.
     */
    private function fillSessionStats(array &$summary, Collection &$upcomingSessions, Carbon $now): void
    {
        $todayStr = $now->toDateString();

        if (Schema::hasTable('booking_details') && Schema::hasTable('bookings')) {
            $summary['sessions_today'] = BookingDetail::whereDate('tanggal_sesi', $todayStr)
                ->whereHas('booking', fn ($q) => $q->where('status_booking', BookingStatus::CONFIRMED->value))
                ->count();

            $sessions = BookingDetail::with(['booking', 'room.branch'])
                ->whereDate('tanggal_sesi', '>=', $todayStr)
                ->whereHas('booking', fn ($q) => $q->whereIn('status_booking', [
                    BookingStatus::CONFIRMED->value,
                    BookingStatus::PENDING->value,
                ]))
                ->orderBy('tanggal_sesi')
                ->orderBy('jam_mulai')
                ->take(5)
                ->get();

            $upcomingSessions = $sessions->map(function (BookingDetail $detail) use ($todayStr) {
                $dateStr = $detail->tanggal_sesi?->toDateString() ?? $todayStr;
                $dateLabel = $dateStr === $todayStr
                    ? 'Hari Ini'
                    : ($detail->tanggal_sesi
                        ? $detail->tanggal_sesi->day . ' ' . self::MONTH_SHORT[$detail->tanggal_sesi->month]
                        : '-');

                return [
                    'kode' => $detail->booking?->kode_booking ?? '-',
                    'pelanggan' => $detail->booking?->nama_pelanggan ?? '-',
                    'room' => $detail->room?->nama_room ?? 'Studio',
                    'cabang' => $detail->room?->cabang_label ?? '',
                    'jam' => substr((string) $detail->jam_mulai, 0, 5),
                    'tanggal_label' => $dateLabel,
                    'is_today' => $dateStr === $todayStr,
                    'status' => $detail->booking?->status_booking,
                    'url' => $detail->booking ? route('admin.booking.show', $detail->booking->id_booking) : '#',
                ];
            });
        }
    }

    /**
     * Kumpulkan statistik antrian edit foto, verifikasi bayar pending, dan item prioritas.
     */
    private function fillEditStats(array &$summary, Collection &$actionItems): void
    {
        if (Schema::hasTable('payments')) {
            $summary['payment_pending'] = Payment::where('status_pembayaran', 'pending')->count();

            $pendingPayments = Payment::with('booking')
                ->where('status_pembayaran', 'pending')
                ->orderBy('created_at', 'asc')
                ->take(4)
                ->get();

            foreach ($pendingPayments as $pmt) {
                if (! $pmt->booking) {
                    continue;
                }
                $actionItems->push([
                    'kode' => $pmt->booking->kode_booking,
                    'label' => 'Verifikasi Bayar',
                    'sub' => $pmt->booking->nama_pelanggan . ' · Rp ' . number_format((float) $pmt->jumlah_bayar, 0, ',', '.'),
                    'waktu' => $pmt->created_at,
                    'badge_class' => 'bg-amber-50 text-amber-800 border border-amber-200',
                    'url' => route('admin.booking.show', $pmt->booking->id_booking),
                ]);
            }
        }

        if (Schema::hasTable('photo_edit_requests')) {
            $counts = PhotoEditRequest::selectRaw('status_edit, COUNT(*) as total')
                ->groupBy('status_edit')
                ->pluck('total', 'status_edit');

            $waiting = (int) ($counts[EditStatus::MENUNGGU_VERIFIKASI->value] ?? 0);
            $queued = (int) ($counts[EditStatus::PENDING->value] ?? 0);
            $processing = (int) ($counts[EditStatus::DIPROSES->value] ?? 0);
            $ready = (int) ($counts[EditStatus::SELESAI->value] ?? 0);
            $sent = (int) ($counts[EditStatus::DIKIRIM->value] ?? 0);

            $summary['edit_waiting'] = $waiting;
            $summary['edit_processing'] = $processing + $queued;
            $summary['edit_ready'] = $ready;
            $summary['edit_sent'] = $sent;
            $summary['edit_active'] = $waiting + $queued + $processing + $ready;
            $summary['edit_total'] = PhotoEditRequest::count();

            $needActionRequests = PhotoEditRequest::with('room')
                ->whereIn('status_edit', [
                    EditStatus::MENUNGGU_VERIFIKASI->value,
                    EditStatus::SELESAI->value,
                ])
                ->orderBy('created_at', 'asc')
                ->take(5)
                ->get();

            foreach ($needActionRequests as $req) {
                $isVerify = $req->status_edit === EditStatus::MENUNGGU_VERIFIKASI;
                $actionItems->push([
                    'kode' => $req->kode_request,
                    'label' => $isVerify ? 'Verifikasi Edit' : 'Siap Kirim WA',
                    'sub' => $req->nama_pelanggan . ' · ' . ($req->room?->nama_room ?? 'Studio'),
                    'waktu' => $req->created_at,
                    'badge_class' => $isVerify
                        ? 'bg-amber-50 text-amber-800 border border-amber-200'
                        : 'bg-teal-50 text-teal-800 border border-teal-200',
                    'url' => route('admin.edit-foto.show', $req->id_request),
                ]);
            }
        }

        if (Schema::hasTable('photo_deliveries')) {
            $summary['delivery_failed'] = PhotoDelivery::where('status_pengiriman', 'failed')->count();
        }
    }

    /**
     * Kumpulkan kesiapan cabang, ruangan, katalog frame, dan koneksi Google Drive.
     */
    private function fillInfrastructureStats(array &$summary, Collection &$branches, array &$driveStatus): void
    {
        if (Schema::hasTable('rooms')) {
            $summary['rooms_total'] = Room::count();
            $summary['rooms_active'] = Room::where('status', 'aktif')->count();
        }

        if (Schema::hasTable('branches')) {
            $branches = Branch::withCount('rooms')
                ->where('is_active', true)
                ->orderBy('urutan')
                ->orderBy('id_branch')
                ->get();
            $summary['branches_active'] = $branches->count();
        }

        if (Schema::hasTable('frames')) {
            $summary['frames_active'] = Frame::where('is_active', true)->count();
        }

        try {
            $driveStatus = app(GoogleDriveStorage::class)->getConnectionStatus();
        } catch (\Throwable $e) {
            $driveStatus = ['configured' => false, 'email' => null];
        }
    }

    /**
     * Bangun seri aktivitas 7 hari terakhir (booking & request edit) untuk grafik batang.
     *
     * @return array<int, array{day: string, date: string, bookings: int, edits: int, is_today: bool}>
     */
    private function buildWeeklyActivity(Carbon $now): array
    {
        $start = $now->copy()->subDays(6)->startOfDay();
        $bookingsByDate = collect();
        $editsByDate = collect();

        if (Schema::hasTable('bookings')) {
            $bookingsByDate = Booking::where('created_at', '>=', $start)
                ->get(['id_booking', 'created_at'])
                ->groupBy(fn ($b) => $b->created_at?->toDateString() ?? '');
        }

        if (Schema::hasTable('photo_edit_requests')) {
            $editsByDate = PhotoEditRequest::where('created_at', '>=', $start)
                ->get(['id_request', 'created_at'])
                ->groupBy(fn ($e) => $e->created_at?->toDateString() ?? '');
        }

        $series = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = $now->copy()->subDays($i);
            $key = $day->toDateString();

            $series[] = [
                'day' => self::DAY_SHORT[$day->dayOfWeek],
                'date' => $day->day . ' ' . self::MONTH_SHORT[$day->month],
                'bookings' => ($bookingsByDate[$key] ?? collect())->count(),
                'edits' => ($editsByDate[$key] ?? collect())->count(),
                'is_today' => $i === 0,
            ];
        }

        return $series;
    }
}
