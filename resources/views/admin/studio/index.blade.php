@extends('layouts.admin')
@section('title', 'Kelola Studio')
@section('content')
<div class="space-y-6">
    {{-- Header Section --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black tracking-tight text-[#172033]">Kelola Studio &amp; Cabang</h1>
            <p class="mt-0.5 text-xs text-slate-500">Daftar ruangan per cabang yang terdaftar di database.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.branches.index') }}"
                class="rounded-md border border-slate-300 bg-white px-3.5 py-2.5 text-xs font-bold text-[#172033] transition hover:bg-slate-50">
                <i class="fa-solid fa-location-dot mr-1.5 text-[#7b2631]"></i> Edit Lokasi &amp; Jam Cabang
            </a>
            <a href="{{ route('admin.studio.create') }}"
                class="rounded-md bg-[#172033] px-4 py-2.5 text-xs font-bold text-white transition hover:bg-[#7b2631]">
                <i class="fa-solid fa-plus mr-1.5"></i> Tambah Ruangan Baru
            </a>
        </div>
    </div>

    {{-- Ringkasan Per Cabang --}}
    <div class="grid gap-4 sm:grid-cols-2">
        @foreach ($branches as $idx => $branch)
            @php
                $branchRooms = $roomsByBranch[$branch->kode_cabang] ?? collect();
                $studioCount = $branchRooms->filter(fn ($r) => !$r->isPhotoBooth())->count();
                $boothCount = $branchRooms->filter(fn ($r) => $r->isPhotoBooth())->count();
            @endphp
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg {{ $idx % 2 === 0 ? 'bg-[#172033]' : 'bg-[#7b2631]' }} text-white">
                            <i class="fa-solid {{ $branch->bisa_booking ? 'fa-location-dot' : 'fa-store' }}"></i>
                        </span>
                        <div class="min-w-0">
                            <h2 class="truncate text-sm font-black text-[#172033]">Cabang {{ $branch->nama_cabang }}</h2>
                            <p class="truncate text-xs text-slate-500">{{ $branch->alamat }}</p>
                        </div>
                    </div>
                    <span class="shrink-0 rounded-full bg-[#f3f0e8] px-3 py-1 font-mono text-xs font-black text-[#7b2631]">
                        {{ $branchRooms->count() }} Ruangan
                    </span>
                </div>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-600">
                    <div class="flex flex-wrap gap-2">
                        @if ($studioCount > 0)
                            <span class="rounded bg-sky-50 px-2 py-0.5 font-bold text-sky-800">
                                {{ $studioCount }} Photo Studio (Booking Online)
                            </span>
                        @endif
                        @if ($boothCount > 0)
                            <span class="rounded bg-amber-50 px-2 py-0.5 font-bold text-amber-800">
                                {{ $boothCount }} Photo Booth (Walk-In)
                            </span>
                        @endif
                        @if ($studioCount === 0 && $boothCount === 0)
                            <span class="rounded bg-slate-100 px-2 py-0.5 font-semibold text-slate-500">Belum ada ruangan</span>
                        @endif
                    </div>
                    <span class="font-mono text-slate-400 tabular-nums">{{ $branch->compactHoursSummary() }}</span>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Tab Navigation Dinamis Semua Cabang --}}
    <div class="border-b border-slate-200 overflow-x-auto">
        <nav class="-mb-px flex space-x-6" aria-label="Tabs Cabang Studio">
            @foreach ($branches as $idx => $branch)
                @php
                    $isCurrent = $activeTab === $branch->kode_cabang;
                    $branchCount = ($roomsByBranch[$branch->kode_cabang] ?? collect())->count();
                    $activeColor = $idx % 2 === 0 ? '#172033' : '#7b2631';
                @endphp
                <button type="button"
                    data-tab-target="tab-{{ $branch->kode_cabang }}"
                    data-cabang-code="{{ $branch->kode_cabang }}"
                    data-active-color="{{ $activeColor }}"
                    class="tab-btn whitespace-nowrap inline-flex items-center gap-2 border-b-2 pb-3.5 text-sm font-black transition cursor-pointer {{ $isCurrent ? ($idx % 2 === 0 ? 'border-[#172033] text-[#172033]' : 'border-[#7b2631] text-[#7b2631]') : 'border-transparent text-slate-400 hover:border-slate-300 hover:text-slate-700' }}">
                    <i class="fa-solid {{ $branch->bisa_booking ? 'fa-location-dot' : 'fa-store' }}"></i>
                    <span>Cabang {{ $branch->nama_cabang }}</span>
                    <span class="rounded-full {{ $isCurrent ? ($idx % 2 === 0 ? 'bg-[#172033] text-white' : 'bg-[#7b2631] text-white') : 'bg-slate-100 text-slate-600' }} px-2 py-0.5 text-xs font-bold">
                        {{ $branchCount }}
                    </span>
                </button>
            @endforeach
        </nav>
    </div>

    @foreach ($branches as $idx => $branch)
        @php
            $branchRooms = $roomsByBranch[$branch->kode_cabang] ?? collect();
            $isCurrent = $activeTab === $branch->kode_cabang;
        @endphp
        <div id="tab-{{ $branch->kode_cabang }}" class="tab-content {{ $isCurrent ? '' : 'hidden' }} space-y-4">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Ruangan Cabang {{ $branch->nama_cabang }}</span>
                <a href="{{ route('admin.studio.create', ['cabang' => $branch->kode_cabang]) }}" class="text-xs font-bold {{ $idx % 2 === 0 ? 'text-[#172033]' : 'text-[#7b2631]' }} hover:underline">
                    + Tambah di {{ $branch->nama_cabang }}
                </a>
            </div>

            @include('admin.studio.partials.table', [
                'roomList' => $branchRooms,
                'cabangName' => $branch->nama_cabang,
                'cabangCode' => $branch->kode_cabang,
            ])
        </div>
    @endforeach
</div>
@endsection

@push('scripts')
<script>
(function () {
    const tabBtns = document.querySelectorAll('.tab-btn');
    const tabContents = document.querySelectorAll('.tab-content');

    tabBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            const targetId = this.getAttribute('data-tab-target');
            const cabangCode = this.getAttribute('data-cabang-code');
            const useCrimson = this.getAttribute('data-active-color') === '#7b2631';

            tabBtns.forEach(b => {
                b.className = 'tab-btn whitespace-nowrap inline-flex items-center gap-2 border-b-2 border-transparent pb-3.5 text-sm font-black text-slate-400 hover:border-slate-300 hover:text-slate-700 transition cursor-pointer';
                const badge = b.querySelector('span:last-child');
                if (badge) badge.className = 'rounded-full bg-slate-100 text-slate-600 px-2 py-0.5 text-xs font-bold';
            });

            if (useCrimson) {
                this.className = 'tab-btn whitespace-nowrap inline-flex items-center gap-2 border-b-2 border-[#7b2631] pb-3.5 text-sm font-black text-[#7b2631] transition cursor-pointer';
                const badge = this.querySelector('span:last-child');
                if (badge) badge.className = 'rounded-full bg-[#7b2631] text-white px-2 py-0.5 text-xs font-bold';
            } else {
                this.className = 'tab-btn whitespace-nowrap inline-flex items-center gap-2 border-b-2 border-[#172033] pb-3.5 text-sm font-black text-[#172033] transition cursor-pointer';
                const badge = this.querySelector('span:last-child');
                if (badge) badge.className = 'rounded-full bg-[#172033] text-white px-2 py-0.5 text-xs font-bold';
            }

            tabContents.forEach(c => {
                if (c.id === targetId) {
                    c.classList.remove('hidden', 'panel-reveal');
                    void c.offsetWidth;
                    c.classList.add('panel-reveal');
                } else {
                    c.classList.add('hidden');
                    c.classList.remove('panel-reveal');
                }
            });

            if (cabangCode) {
                const url = new URL(window.location);
                url.searchParams.set('tab', cabangCode);
                window.history.replaceState({}, '', url);
            }
        });
    });
})();
</script>
@endpush
