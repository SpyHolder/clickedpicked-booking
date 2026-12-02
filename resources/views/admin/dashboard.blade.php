@extends('layouts.admin')
@section('title', 'Dashboard Studio')
@section('content')
@php
    $weekMax = max(1, collect($weeklyActivity)->max(fn ($d) => max($d['bookings'], $d['edits'])));
    $weekBookings = collect($weeklyActivity)->sum('bookings');
    $weekEdits = collect($weeklyActivity)->sum('edits');
    $bookingTotal = max(1, (int) ($summary['booking_total'] ?? 0));
    $editTotal = max(1, (int) ($summary['edit_total'] ?? 0));
@endphp

<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-xs font-semibold text-[#7b2631]">{{ $todayLabel }}</p>
            <h1 class="mt-0.5 text-2xl font-black tracking-tight text-[#172033]">Dashboard Studio</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.booking.index') }}"
                class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 text-xs font-bold text-[#172033] transition hover:bg-slate-50">
                <i class="fa-solid fa-receipt text-slate-400" aria-hidden="true"></i>
                <span>Kelola Booking</span>
            </a>
            <a href="{{ route('admin.edit-foto.create') }}"
                class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#172033] px-4 text-xs font-bold text-white transition hover:bg-[#7b2631]">
                <i class="fa-solid fa-plus text-[11px]" aria-hidden="true"></i>
                <span>Input Request Edit</span>
            </a>
        </div>
    </div>

    {{-- 4 Ringkasan Utama --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <a href="{{ route('admin.booking.index', ['status' => 'confirmed']) }}"
            class="group rounded-xl border border-slate-200 bg-white p-4 transition hover:border-slate-300">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">Omzet Terkonfirmasi</span>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#f3f0e8] text-[#7b2631]">
                    <i class="fa-solid fa-wallet text-xs" aria-hidden="true"></i>
                </span>
            </div>
            <p class="mt-2.5 text-2xl font-black tracking-tight text-[#172033] tabular-nums">
                Rp {{ number_format((float) $summary['revenue'], 0, ',', '.') }}
            </p>
            <p class="mt-1 text-xs text-slate-500">
                {{ $summary['confirmed_count'] }} dari {{ $summary['booking_total'] }} booking valid
            </p>
        </a>

        <a href="{{ route('admin.booking.index', ['status' => $summary['payment_pending'] > 0 ? 'pending' : 'confirmed']) }}"
            class="group rounded-xl border border-slate-200 bg-white p-4 transition hover:border-slate-300">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">Sesi Hari Ini</span>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 text-emerald-700">
                    <i class="fa-solid fa-camera text-xs" aria-hidden="true"></i>
                </span>
            </div>
            <p class="mt-2.5 text-2xl font-black tracking-tight text-[#172033] tabular-nums">
                {{ $summary['sessions_today'] }} Sesi
            </p>
            <p class="mt-1 text-xs {{ $summary['payment_pending'] > 0 ? 'font-semibold text-amber-700' : 'text-slate-500' }}">
                {{ $summary['payment_pending'] > 0 ? $summary['payment_pending'] . ' bukti bayar tunggu verifikasi' : 'Tidak ada pembayaran tertunda' }}
            </p>
        </a>

        <a href="{{ route('admin.edit-foto.index') }}"
            class="group rounded-xl border border-slate-200 bg-white p-4 transition hover:border-slate-300">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">Antrian Edit Foto</span>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-sky-50 text-sky-700">
                    <i class="fa-solid fa-wand-magic-sparkles text-xs" aria-hidden="true"></i>
                </span>
            </div>
            <p class="mt-2.5 text-2xl font-black tracking-tight text-[#172033] tabular-nums">
                {{ $summary['edit_active'] }} Aktif
            </p>
            <p class="mt-1 text-xs text-slate-500">
                {{ $summary['edit_waiting'] }} verifikasi · {{ $summary['edit_processing'] }} proses · {{ $summary['edit_ready'] }} siap kirim
            </p>
        </a>

        <a href="{{ route('admin.studio.index') }}"
            class="group rounded-xl border border-slate-200 bg-white p-4 transition hover:border-slate-300">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">Operasional Studio</span>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 text-[#172033]">
                    <i class="fa-solid fa-store text-xs" aria-hidden="true"></i>
                </span>
            </div>
            <p class="mt-2.5 text-2xl font-black tracking-tight text-[#172033] tabular-nums">
                {{ $summary['rooms_active'] }} / {{ $summary['rooms_total'] }} Ruang
            </p>
            <p class="mt-1 text-xs text-slate-500">
                {{ $summary['branches_active'] }} cabang aktif · {{ $summary['frames_active'] }} frame aktif
            </p>
        </a>
    </div>

    {{-- Bagian Utama: Grafik + Jadwal vs Antrian Tugas + Status --}}
    <div class="grid gap-6 xl:grid-cols-[1.35fr_0.65fr] items-start">
        <div class="space-y-6">
            {{-- Grafik Aktivitas 7 Hari Terakhir --}}
            <div class="rounded-xl border border-slate-200 bg-white p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-black text-[#172033]">Aktivitas 7 Hari Terakhir</h2>
                        <p class="text-xs text-slate-500 tabular-nums">
                            {{ $weekBookings }} booking baru · {{ $weekEdits }} permintaan edit foto
                        </p>
                    </div>
                    <div class="flex items-center gap-4 text-xs text-slate-600">
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-2.5 w-2.5 rounded-xs bg-[#172033]"></span> Booking
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-2.5 w-2.5 rounded-xs bg-[#7b2631]"></span> Edit Foto
                        </span>
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-7 gap-2 sm:gap-3 pt-2">
                    @foreach ($weeklyActivity as $bar)
                        @php
                            $bPct = $bar['bookings'] > 0 ? max(12, (int) round(($bar['bookings'] / $weekMax) * 100)) : 4;
                            $ePct = $bar['edits'] > 0 ? max(12, (int) round(($bar['edits'] / $weekMax) * 100)) : 4;
                        @endphp
                        <div class="flex flex-col items-center">
                            <div class="flex h-32 w-full items-end justify-center gap-1 rounded-lg bg-[#fbf8f2] px-1.5 pb-1.5 pt-4">
                                <div class="group relative flex h-full w-3 sm:w-4 items-end">
                                    <div class="w-full rounded-t-sm transition-all duration-300 {{ $bar['bookings'] > 0 ? 'bg-[#172033]' : 'bg-slate-200' }}"
                                        style="height: {{ $bPct }}%"
                                        title="{{ $bar['date'] }}: {{ $bar['bookings'] }} booking">
                                    </div>
                                    @if ($bar['bookings'] > 0)
                                        <span class="absolute -top-4 left-1/2 -translate-x-1/2 font-mono text-[10px] font-bold text-[#172033]">{{ $bar['bookings'] }}</span>
                                    @endif
                                </div>
                                <div class="group relative flex h-full w-3 sm:w-4 items-end">
                                    <div class="w-full rounded-t-sm transition-all duration-300 {{ $bar['edits'] > 0 ? 'bg-[#7b2631]' : 'bg-slate-200' }}"
                                        style="height: {{ $ePct }}%"
                                        title="{{ $bar['date'] }}: {{ $bar['edits'] }} request edit">
                                    </div>
                                    @if ($bar['edits'] > 0)
                                        <span class="absolute -top-4 left-1/2 -translate-x-1/2 font-mono text-[10px] font-bold text-[#7b2631]">{{ $bar['edits'] }}</span>
                                    @endif
                                </div>
                            </div>
                            <p class="mt-2 text-[11px] font-bold {{ $bar['is_today'] ? 'text-[#7b2631]' : 'text-[#172033]' }}">
                                {{ $bar['is_today'] ? 'Hari Ini' : $bar['day'] }}
                            </p>
                            <p class="text-[10px] text-slate-400 tabular-nums">{{ $bar['date'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Jadwal Sesi Terdekat --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3.5">
                    <div>
                        <h2 class="text-sm font-black text-[#172033]">Jadwal Sesi Terdekat</h2>
                        <p class="text-xs text-slate-500">Sesi studio aktif hari ini dan hari berikutnya.</p>
                    </div>
                    <a href="{{ route('admin.booking.index') }}" class="text-xs font-bold text-[#7b2631] hover:underline">
                        Semua Jadwal <i class="fa-solid fa-arrow-right ml-1 text-[10px]" aria-hidden="true"></i>
                    </a>
                </div>

                @if ($upcomingSessions->isEmpty())
                    <div class="px-5 py-8 text-center text-xs text-slate-500">
                        Belum ada jadwal sesi mendatang untuk hari ini atau berikutnya.
                    </div>
                @else
                    <div class="divide-y divide-slate-200">
                        @foreach ($upcomingSessions as $sesi)
                            <a href="{{ $sesi['url'] }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 transition hover:bg-slate-50/70">
                                <div class="flex items-center gap-3.5 min-w-0">
                                    <div class="w-16 shrink-0 rounded-lg px-2 py-1.5 text-center tabular-nums {{ $sesi['is_today'] ? 'bg-[#7b2631] text-white' : 'bg-[#f4ede3] text-[#172033]' }}">
                                        <p class="text-[10px] font-bold uppercase">{{ $sesi['tanggal_label'] }}</p>
                                        <p class="font-mono text-xs font-black">{{ $sesi['jam'] }}</p>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-bold text-[#172033]">
                                            {{ $sesi['pelanggan'] }}
                                            <span class="ml-1.5 font-mono text-xs font-normal text-slate-400">{{ $sesi['kode'] }}</span>
                                        </p>
                                        <p class="truncate text-xs text-slate-500">
                                            {{ $sesi['room'] }}{{ $sesi['cabang'] ? ' · ' . $sesi['cabang'] : '' }}
                                        </p>
                                    </div>
                                </div>

                                @if ($sesi['status'])
                                    <span class="status-badge {{ $sesi['status']->value === 'confirmed' ? 'border border-emerald-200 bg-emerald-50 text-emerald-800' : 'border border-amber-200 bg-amber-50 text-amber-800' }}">
                                        {{ $sesi['status']->label() }}
                                    </span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- Kolom Kanan: Perlu Tindakan + Komposisi + Cabang/Integrasi --}}
        <div class="space-y-6">
            {{-- Perlu Tindakan --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3.5">
                    <h2 class="text-sm font-black text-[#172033]">Perlu Tindakan</h2>
                    @if ($actionItems->isNotEmpty())
                        <span class="rounded-full bg-amber-100 px-2.5 py-0.5 font-mono text-[11px] font-bold text-amber-900">
                            {{ $actionItems->count() }}
                        </span>
                    @endif
                </div>

                @if ($actionItems->isEmpty())
                    <div class="flex items-center gap-2.5 px-5 py-5 text-xs text-emerald-800 bg-emerald-50/40">
                        <i class="fa-solid fa-circle-check text-emerald-600" aria-hidden="true"></i>
                        <span>Semua verifikasi pembayaran &amp; edit foto sudah tertangani.</span>
                    </div>
                @else
                    <div class="divide-y divide-slate-200">
                        @foreach ($actionItems as $item)
                            <div class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50/70 transition">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="font-mono text-xs font-bold text-[#172033]">{{ $item['kode'] }}</span>
                                        <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $item['badge_class'] }}">{{ $item['label'] }}</span>
                                    </div>
                                    <p class="mt-0.5 truncate text-xs text-slate-500">{{ $item['sub'] }}</p>
                                </div>
                                <a href="{{ $item['url'] }}"
                                    class="shrink-0 rounded-md bg-[#172033] px-2.5 py-1.5 text-[11px] font-bold text-white transition hover:bg-[#7b2631]">
                                    Proses
                                </a>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Komposisi Status --}}
            <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-5">
                <div>
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold text-[#172033]">Status Booking</span>
                        <span class="font-mono text-slate-400 tabular-nums">{{ $summary['booking_total'] }} total</span>
                    </div>
                    <div class="mt-2 flex h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                        @if ($summary['booking_total'] > 0)
                            @foreach ($bookingBreakdown as $seg)
                                @if ($seg['count'] > 0)
                                    <div class="{{ $seg['color'] }}"
                                        style="width: {{ ($seg['count'] / $bookingTotal) * 100 }}%"
                                        title="{{ $seg['label'] }}: {{ $seg['count'] }}"></div>
                                @endif
                            @endforeach
                        @endif
                    </div>
                    <div class="mt-2.5 grid grid-cols-2 gap-1.5 text-[11px] text-slate-600 tabular-nums">
                        @foreach ($bookingBreakdown as $seg)
                            <div class="flex items-center gap-1.5">
                                <span class="h-2 w-2 rounded-full {{ $seg['dot'] }}"></span>
                                <span>{{ $seg['label'] }} ({{ $seg['count'] }})</span>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="border-t border-slate-100 pt-4">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold text-[#172033]">Pipeline Edit Foto</span>
                        <span class="font-mono text-slate-400 tabular-nums">{{ $summary['edit_total'] }} total</span>
                    </div>
                    @php
                        $editSegments = [
                            ['label' => 'Menunggu', 'count' => $summary['edit_waiting'], 'color' => 'bg-amber-500', 'dot' => 'bg-amber-500'],
                            ['label' => 'Diproses', 'count' => $summary['edit_processing'], 'color' => 'bg-sky-600', 'dot' => 'bg-sky-600'],
                            ['label' => 'Siap Kirim', 'count' => $summary['edit_ready'], 'color' => 'bg-teal-600', 'dot' => 'bg-teal-600'],
                            ['label' => 'Terkirim', 'count' => $summary['edit_sent'], 'color' => 'bg-emerald-600', 'dot' => 'bg-emerald-600'],
                        ];
                    @endphp
                    <div class="mt-2 flex h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                        @if ($summary['edit_total'] > 0)
                            @foreach ($editSegments as $seg)
                                @if ($seg['count'] > 0)
                                    <div class="{{ $seg['color'] }}"
                                        style="width: {{ ($seg['count'] / $editTotal) * 100 }}%"
                                        title="{{ $seg['label'] }}: {{ $seg['count'] }}"></div>
                                @endif
                            @endforeach
                        @endif
                    </div>
                    <div class="mt-2.5 grid grid-cols-2 gap-1.5 text-[11px] text-slate-600 tabular-nums">
                        @foreach ($editSegments as $seg)
                            <div class="flex items-center gap-1.5">
                                <span class="h-2 w-2 rounded-full {{ $seg['dot'] }}"></span>
                                <span>{{ $seg['label'] }} ({{ $seg['count'] }})</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Cabang & Integrasi --}}
            <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">Cabang &amp; Sistem</h2>
                    <a href="{{ route('admin.branches.index') }}" class="text-xs font-semibold text-[#7b2631] hover:underline">Kelola</a>
                </div>

                <div class="space-y-2 text-xs">
                    @foreach ($branches as $branch)
                        <div class="flex items-center justify-between rounded-lg bg-[#fbf8f2] px-3 py-2">
                            <div class="min-w-0">
                                <p class="font-bold text-[#172033]">Cabang {{ $branch->nama_cabang }}</p>
                                <p class="truncate text-[11px] text-slate-500">{{ $branch->compactHoursSummary() }}</p>
                            </div>
                            <span class="shrink-0 font-mono text-[11px] font-bold text-slate-600">{{ $branch->rooms_count }} ruang</span>
                        </div>
                    @endforeach

                    <a href="{{ route('admin.settings.edit') }}"
                        class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 transition hover:bg-slate-50">
                        <span class="font-semibold text-[#172033]">
                            <i class="fa-brands fa-google-drive mr-1.5 text-slate-500" aria-hidden="true"></i> Google Drive
                        </span>
                        <span class="text-[11px] font-bold {{ !empty($driveStatus['configured']) ? 'text-emerald-700' : 'text-amber-700' }}">
                            {{ !empty($driveStatus['configured']) ? 'Tersambung' : 'Belum Terhubung' }}
                        </span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    {{-- Booking Terbaru --}}
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3.5">
            <h2 class="text-sm font-black text-[#172033]">Booking Terbaru</h2>
            <a href="{{ route('admin.booking.index') }}" class="text-xs font-bold text-[#7b2631] hover:underline">
                Lihat Semua <i class="fa-solid fa-arrow-right ml-1 text-[10px]" aria-hidden="true"></i>
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b border-slate-200 bg-slate-50/70 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="px-4 py-2.5">Kode</th>
                        <th class="px-4 py-2.5">Pelanggan</th>
                        <th class="px-4 py-2.5">Sesi</th>
                        <th class="px-4 py-2.5">Total</th>
                        <th class="px-4 py-2.5">Status</th>
                        <th class="px-4 py-2.5 text-right">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse ($recentBookings as $b)
                        @php
                            $st = $b->status_booking;
                            $badgeCls = match ($st?->value) {
                                'confirmed' => 'border border-emerald-200 bg-emerald-50 text-emerald-800',
                                'pending' => 'border border-amber-200 bg-amber-50 text-amber-800',
                                'done' => 'border border-slate-200 bg-slate-100 text-slate-700',
                                default => 'border border-red-200 bg-red-50 text-red-700',
                            };
                        @endphp
                        <tr class="transition hover:bg-slate-50/60">
                            <td class="px-4 py-2.5 font-mono text-xs font-bold text-[#172033]">{{ $b->kode_booking }}</td>
                            <td class="px-4 py-2.5 text-xs font-semibold text-[#172033]">{{ $b->nama_pelanggan }}</td>
                            <td class="px-4 py-2.5 text-xs text-slate-500 tabular-nums">{{ $b->details_count }} sesi</td>
                            <td class="px-4 py-2.5 text-xs font-bold text-[#172033] tabular-nums">
                                Rp {{ number_format((float) $b->total_harga, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-2.5">
                                <span class="status-badge {{ $badgeCls }}">{{ $st?->label() ?? '-' }}</span>
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <a href="{{ route('admin.booking.show', $b->id_booking) }}"
                                    class="text-xs font-bold text-[#7b2631] hover:underline">
                                    Buka
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-8 text-center text-xs text-slate-500">
                                Belum ada data booking masuk.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
