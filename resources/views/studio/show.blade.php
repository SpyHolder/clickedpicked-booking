@extends('layouts.app')
@section('title', $room->cabang_label . ' — ' . $room->nama_room)
@section('content')
@php
    $isBooth = $room->isPhotoBooth();
    $firstRoomImage = $room->images->first();
    $photoUrl = $firstRoomImage
        ? $firstRoomImage->publicUrl()
        : asset($isBooth ? 'assets/img/photo-f78164006-960.jpg' : 'assets/img/photo-f39702528-1280.jpg');
    $activeCaption = $firstRoomImage?->keterangan ?: ($room->cabang_label . ' — ' . $room->nama_room);
    $galleryItems = $room->images->map(fn ($img, $idx) => [
        'url' => $img->publicUrl(),
        'caption' => $img->keterangan ?: ($room->nama_room . ' · Foto #' . ($idx + 1)),
    ])->values();
    if ($galleryItems->isEmpty()) {
        $galleryItems = collect([[
            'url' => $photoUrl,
            'caption' => $activeCaption,
        ]]);
    }
@endphp

<section class="py-10 sm:py-16">
    <div class="t-wrap">
        <a href="{{ route('studio.index') }}" class="t-link text-sm">
            <i class="fa-solid fa-arrow-left text-xs" aria-hidden="true"></i>
            <span>Kembali ke daftar studio</span>
        </a>

        {{-- Room Header --}}
        <div class="mt-6 flex flex-wrap items-baseline justify-between gap-4 pb-6 border-b border-[var(--line)]">
            <div>
                <p class="t-label text-[#7b2631] font-medium">
                    {{ $room->cabang_label }} · {{ $room->jenis_room_label }}
                </p>
                <h1 class="t-h1 mt-1">
                    {{ $room->cabang_label }} — {{ $room->nama_room }}
                </h1>
            </div>
            <div class="flex items-center gap-2.5 tabular-nums">
                <span class="status-badge {{ $isBooth ? 'bg-[#e7dfcf] text-[#1e1b16]' : 'bg-[#1e1b16] text-[#f4efe5]' }}">
                    {{ $isBooth ? 'Khusus Walk-In' : 'Bisa Booking Online' }}
                </span>
                <span class="status-badge border border-[var(--line-strong)] bg-[#faf7f1] text-[#1e1b16]">
                    Maks. {{ $room->kapasitas }} orang
                </span>
            </div>
        </div>

        {{-- 7/5 Architectural Split: Left Photograph & Specs, Right Pricing / Walk-In Panel --}}
        <div class="mt-8 grid gap-10 lg:grid-cols-12 items-start">

            {{-- Left Column (Cols 1-7): Clean Photo Preview, Gallery Switcher & Ruled Specifications --}}
            <div class="lg:col-span-7 space-y-6">
                <div class="space-y-3" id="studio-viewer">
                    <script id="studio-gallery-json" type="application/json">@json($galleryItems)</script>
                    <div id="studio-photo-stage"
                        class="img-skeleton relative aspect-[4/3] w-full overflow-hidden rounded-2xl border border-[var(--line)] bg-[#faf7f1] select-none cursor-pointer">
                        <img id="studio-main-photo"
                            src="{{ $photoUrl }}"
                            alt="{{ $activeCaption }}"
                            width="1200" height="900"
                            draggable="false"
                            class="h-full w-full select-none object-contain">

                        @if ($galleryItems->count() > 1)
                            <span id="studio-photo-counter"
                                class="pointer-events-none absolute left-3 top-3 z-10 rounded-full bg-[#181715]/75 px-3 py-1 font-mono text-[11px] font-semibold text-white tabular-nums backdrop-blur-xs">
                                1 / {{ $galleryItems->count() }}
                            </span>

                            <button type="button" id="studio-prev-btn"
                                class="absolute left-3 top-1/2 z-10 -translate-y-1/2 flex h-9 w-9 items-center justify-center rounded-full border border-[var(--line)] bg-white/95 text-[#181715] shadow-xs transition hover:border-[#7b2631] hover:bg-[#7b2631] hover:text-white cursor-pointer"
                                aria-label="Foto studio sebelumnya">
                                <i class="fa-solid fa-chevron-left text-xs" aria-hidden="true"></i>
                            </button>

                            <button type="button" id="studio-next-btn"
                                class="absolute right-3 top-1/2 z-10 -translate-y-1/2 flex h-9 w-9 items-center justify-center rounded-full border border-[var(--line)] bg-white/95 text-[#181715] shadow-xs transition hover:border-[#7b2631] hover:bg-[#7b2631] hover:text-white cursor-pointer"
                                aria-label="Foto studio berikutnya">
                                <i class="fa-solid fa-chevron-right text-xs" aria-hidden="true"></i>
                            </button>
                        @endif

                        <button type="button" id="studio-fullscreen-btn"
                            class="absolute right-3 top-3 z-10 inline-flex min-h-[36px] items-center gap-1.5 rounded-full border border-[var(--line)] bg-white/95 px-3 text-xs font-semibold text-[#181715] shadow-xs transition hover:border-[var(--line-strong)] hover:bg-white cursor-pointer"
                            title="Buka tampilan layar penuh">
                            <i class="fa-solid fa-expand text-[11px] text-[#7b2631]" aria-hidden="true"></i>
                            <span>Perbesar</span>
                        </button>
                    </div>
                </div>

                @if ($room->images->count() > 1)
                    <div class="grid grid-cols-3 gap-3 sm:grid-cols-4" id="studio-thumb-list">
                        @foreach ($room->images->values() as $idx => $img)
                            @php
                                $thumbCaption = $img->keterangan ?: ($room->nama_room . ' · Foto #' . ($idx + 1));
                                $thumbUrl = $img->publicUrl();
                            @endphp
                            <button type="button"
                                class="studio-thumb-btn img-skeleton group relative block w-full p-0 aspect-[4/3] overflow-hidden rounded-xl border bg-[#faf7f1] transition cursor-pointer {{ $idx === 0 ? 'border-[#7b2631] ring-2 ring-[#7b2631]/25' : 'border-[var(--line)] hover:border-[var(--line-strong)]' }}"
                                data-thumb-index="{{ $idx }}"
                                data-thumb-url="{{ $thumbUrl }}"
                                data-thumb-caption="{{ $thumbCaption }}"
                                aria-label="Tampilkan foto {{ $idx + 1 }}: {{ $thumbCaption }}">
                                <img src="{{ $thumbUrl }}"
                                    alt="{{ $thumbCaption }}"
                                    loading="eager"
                                    class="pointer-events-none h-full w-full object-contain transition-transform duration-300 group-hover:scale-105">
                                <span class="pointer-events-none absolute left-1.5 top-1.5 rounded-full px-1.5 py-0.5 font-mono text-[10px] font-bold {{ $idx === 0 ? 'bg-[#7b2631] text-white' : 'bg-[#181715]/70 text-white' }}" data-thumb-badge>
                                    {{ $idx + 1 }}
                                </span>
                            </button>
                        @endforeach
                    </div>
                @endif

                <div class="border-t border-[var(--line)] pt-6">
                    <h2 class="t-h2">Deskripsi dan spesifikasi ruangan</h2>
                    <p class="mt-3 t-body text-[#5c5549]">
                        {{ $room->deskripsi ?: 'Studio nyaman dengan tata cahaya terkalibrasi untuk mengabadikan momen terbaik bersama orang-orang terdekat Anda.' }}
                    </p>

                    @php
                        $branchInfo = $branch ?? $room->branchModel();
                    @endphp
                    <div class="t-rows mt-6 tabular-nums">
                        <div class="t-row">
                            <span class="text-[#5c5549]">Lokasi Cabang</span>
                            <span class="font-medium text-[#1e1b16]">{{ $room->cabang_label }} ({{ $branchInfo?->alamat ?: ($room->cabang === 'jalan_merdeka' ? 'Jl. Merdeka, Kota Lama' : 'Jl. Merdeka, BT 5 Atas') }})</span>
                        </div>
                        <div class="t-row">
                            <span class="text-[#5c5549]">Kategori Ruangan</span>
                            <span class="font-medium text-[#1e1b16]">{{ $room->jenis_room_label }}</span>
                        </div>
                        <div class="t-row">
                            <span class="text-[#5c5549]">Kapasitas Peserta</span>
                            <span class="font-medium text-[#1e1b16]">Hingga {{ $room->kapasitas }} orang</span>
                        </div>
                        <div class="t-row">
                            <span class="text-[#5c5549]">Pemilihan Template Frame</span>
                            <span class="font-medium text-[#1e1b16]">{{ $isBooth ? 'Langsung di layar PC dalam booth' : 'Scan QR katalog frame & akses file Google Drive' }}</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Right Column (Cols 8-12): Tarif Per Orang or Walk-In Notice on --g-alt surface --}}
            <div class="lg:col-span-5 ground-surface border border-[var(--line)] p-7 sm:p-9">
                @if ($isBooth)
                    <span class="status-badge bg-[#1e1b16] text-[#f4efe5]">
                        <i class="fa-solid fa-person-walking text-[11px]" aria-hidden="true"></i>
                        <span>Khusus Walk-In (Tanpa Booking Online)</span>
                    </span>

                    <h2 class="t-h2 mt-4">Langsung datang ke lokasi</h2>
                    <p class="mt-3 t-body text-[#5c5549]">
                        Untuk <strong>Photo Booth</strong>, sistem pemesanan tidak menggunakan reservasi jadwal online. Silakan langsung datang ke cabang <strong>{{ $room->cabang_label }}</strong> dan pilih frame secara mandiri di layar PC dalam ruangan booth.
                    </p>

                    <div class="t-rows mt-6 tabular-nums">
                        @if ($room->pricePerPerson() > 0)
                            <div class="t-row">
                                <span class="text-[#5c5549]">Tarif</span>
                                <span class="font-semibold text-[#7b2631]">Rp {{ number_format($room->pricePerPerson(), 0, ',', '.') }} / orang</span>
                            </div>
                        @endif
                        <div class="t-row">
                            <span class="text-[#5c5549]">Senin – Kamis</span>
                            <span class="font-medium text-[#1e1b16]">{{ $branchInfo ? $branchInfo->weekdayHoursLabel() : '13.00 – 22.00 WIB' }}</span>
                        </div>
                        <div class="t-row">
                            <span class="text-[#5c5549]">Jumat – Minggu</span>
                            <span class="font-medium text-[#1e1b16]">{{ $branchInfo ? $branchInfo->weekendHoursLabel() : '11.00 – 22.00 WIB' }}</span>
                        </div>
                    </div>

                    <div class="mt-6 border border-[var(--line)] bg-[#faf7f1] p-4 text-sm text-[#5c5549]">
                        <p class="font-semibold text-[#1e1b16]">Ingin booking jadwal Photo Studio?</p>
                        <p class="mt-1">Sistem Booking Online tersedia khusus untuk <strong>Photo Studio (Room 2 &amp; Room 3 Cabang Batu 5)</strong>.</p>
                    </div>

                    <a href="{{ route('booking.wizard') }}" class="t-btn t-btn-primary w-full mt-6">
                        <span>Pesan Photo Studio Batu 5</span>
                        <i class="fa-solid fa-arrow-right text-xs m-arrow" aria-hidden="true"></i>
                    </a>
                @else
                    <p class="t-label text-[#7b2631] font-medium">Tarif &amp; ketentuan sesi · {{ $room->nama_room }}</p>
                    <h2 class="t-h2 mt-1">Hitung tarif per orang</h2>
                    <p class="mt-2 text-sm text-[#5c5549]">
                        Biaya dihitung per peserta dengan ruangan terkunci privat untuk grup Anda.
                    </p>

                    <div class="mt-6 bg-[#faf7f1] border border-[var(--line)] p-6 tabular-nums">
                        <div class="flex items-baseline justify-between gap-4 border-b border-[var(--line)] pb-4">
                            <span class="t-label font-medium text-[#7b2631]">Tarif per Orang</span>
                            <p class="font-serif text-3xl text-[#1e1b16]">
                                Rp {{ number_format($room->pricePerPerson(), 0, ',', '.') }}
                            </p>
                        </div>

                        <div class="t-rows mt-4 text-sm">
                            <div class="t-row py-2.5 min-h-[38px]">
                                <span class="text-[#5c5549]">Jumlah Peserta</span>
                                <span class="font-medium text-[#1e1b16]">1 – {{ $room->kapasitas }} orang (privat)</span>
                            </div>
                            <div class="t-row py-2.5 min-h-[38px]">
                                <span class="text-[#5c5549]">Durasi Foto Studio</span>
                                <span class="font-medium text-[#1e1b16]">{{ $room->sessionDurationMenit() }} menit</span>
                            </div>
                            <div class="t-row py-2.5 min-h-[38px]">
                                <span class="text-[#5c5549]">Jeda Antar Booking</span>
                                <span class="font-medium text-[#1e1b16]">{{ $room->slotIntervalMenit() }} menit (termasuk waktu tunggu)</span>
                            </div>
                            <div class="t-row py-2.5 min-h-[38px]">
                                <span class="text-[#5c5549]">Hasil &amp; Layanan</span>
                                <span class="font-medium text-[#1e1b16] text-right">Google Drive + Pilih / Custom Frame</span>
                            </div>
                        </div>

                        <a href="{{ route('booking.wizard', ['room' => $room->id_room]) }}"
                            class="t-btn t-btn-primary w-full mt-6">
                            <span>Booking {{ $room->nama_room }} Sekarang</span>
                            <i class="fa-solid fa-arrow-right text-xs m-arrow" aria-hidden="true"></i>
                        </a>
                    </div>
                @endif
            </div>

        </div>
    </div>
</section>

{{-- Fullscreen Lightbox Modal (Clean Preview) --}}
<div id="studio-lightbox-modal"
    class="fixed inset-0 z-50 hidden flex-col bg-[#181715]/92 backdrop-blur-xs p-3 sm:p-6"
    role="dialog" aria-modal="true" aria-labelledby="lightbox-caption">
    <div class="mx-auto flex w-full max-w-5xl items-center justify-between gap-2 pb-3 text-[#fbf8f2]">
        <div class="flex min-w-0 items-center gap-2.5">
            <span id="lightbox-counter" class="rounded-full border border-white/20 bg-white/10 px-2.5 py-0.5 font-mono text-[11px] tabular-nums">1 / 1</span>
            <p id="lightbox-caption" class="truncate text-xs sm:text-sm font-medium text-[#fbf8f2]/90">{{ $activeCaption }}</p>
        </div>

        <button type="button" id="lightbox-close-btn"
            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-white/25 bg-white/15 text-sm text-white transition hover:bg-white/25 cursor-pointer"
            aria-label="Tutup tampilan layar penuh">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>

    <div id="lightbox-stage"
        class="relative mx-auto flex flex-1 w-full max-w-5xl items-center justify-center overflow-hidden rounded-2xl border border-white/15 bg-[#12110f] select-none">
        <img id="lightbox-img" src="{{ $photoUrl }}" alt="{{ $activeCaption }}" draggable="false"
            class="max-h-full max-w-full h-full w-full select-none object-contain">

        @if ($galleryItems->count() > 1)
            <button type="button" id="lightbox-prev-btn"
                class="absolute left-3 top-1/2 -translate-y-1/2 flex h-10 w-10 items-center justify-center rounded-full border border-white/25 bg-[#181715]/80 text-white transition hover:bg-[#7b2631] cursor-pointer"
                aria-label="Foto sebelumnya">
                <i class="fa-solid fa-chevron-left text-xs" aria-hidden="true"></i>
            </button>
            <button type="button" id="lightbox-next-btn"
                class="absolute right-3 top-1/2 -translate-y-1/2 flex h-10 w-10 items-center justify-center rounded-full border border-white/25 bg-[#181715]/80 text-white transition hover:bg-[#7b2631] cursor-pointer"
                aria-label="Foto berikutnya">
                <i class="fa-solid fa-chevron-right text-xs" aria-hidden="true"></i>
            </button>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const viewer = document.getElementById('studio-viewer');
    const stage = document.getElementById('studio-photo-stage');
    const mainImg = document.getElementById('studio-main-photo');
    if (!viewer || !stage || !mainImg) return;

    let gallery = [];
    const galleryScript = document.getElementById('studio-gallery-json');
    if (galleryScript) {
        try {
            gallery = JSON.parse(galleryScript.textContent || '[]');
        } catch (e) {
            gallery = [];
        }
    }
    if (!gallery.length) {
        gallery = Array.from(document.querySelectorAll('.studio-thumb-btn')).map((btn) => ({
            url: btn.getAttribute('data-thumb-url') || mainImg.src,
            caption: btn.getAttribute('data-thumb-caption') || mainImg.alt,
        }));
    }
    if (!gallery.length) {
        gallery = [{ url: mainImg.src, caption: mainImg.alt }];
    }

    let activeIndex = 0;
    let autoSlideTimer = null;
    let isHovered = false;

    const photoCounter = document.getElementById('studio-photo-counter');
    const thumbList = document.getElementById('studio-thumb-list');
    const thumbBtns = document.querySelectorAll('.studio-thumb-btn');
    const modal = document.getElementById('studio-lightbox-modal');
    const lightboxImg = document.getElementById('lightbox-img');
    const lightboxCaption = document.getElementById('lightbox-caption');
    const lightboxCounter = document.getElementById('lightbox-counter');

    function selectImage(idx) {
        if (!gallery.length) return;
        activeIndex = ((idx % gallery.length) + gallery.length) % gallery.length;
        const item = gallery[activeIndex];

        mainImg.src = item.url;
        mainImg.alt = item.caption;
        if (photoCounter) photoCounter.textContent = `${activeIndex + 1} / ${gallery.length}`;

        thumbBtns.forEach((btn, i) => {
            const active = i === activeIndex;
            btn.classList.toggle('border-[#7b2631]', active);
            btn.classList.toggle('ring-2', active);
            btn.classList.toggle('ring-[#7b2631]/25', active);
            btn.classList.toggle('border-[var(--line)]', !active);
            const badge = btn.querySelector('[data-thumb-badge]');
            if (badge) {
                badge.classList.toggle('bg-[#7b2631]', active);
                badge.classList.toggle('bg-[#181715]/70', !active);
            }
        });

        if (lightboxImg) {
            lightboxImg.src = item.url;
            lightboxImg.alt = item.caption;
        }
        if (lightboxCaption) lightboxCaption.textContent = item.caption;
        if (lightboxCounter) lightboxCounter.textContent = `${activeIndex + 1} / ${gallery.length}`;
    }

    function restartAutoSlide() {
        if (autoSlideTimer) {
            clearInterval(autoSlideTimer);
            autoSlideTimer = null;
        }
        if (gallery.length < 2) return;
        if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return;

        autoSlideTimer = setInterval(() => {
            const isLightboxOpen = modal && !modal.classList.contains('hidden');
            if (isHovered || isLightboxOpen) return;
            selectImage(activeIndex + 1);
        }, 4500);
    }

    thumbList?.addEventListener('click', (e) => {
        const btn = e.target.closest('.studio-thumb-btn');
        if (!btn) return;
        e.preventDefault();
        const idx = Number(btn.getAttribute('data-thumb-index') || 0);
        selectImage(idx);
        restartAutoSlide();
    });

    document.getElementById('studio-prev-btn')?.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        selectImage(activeIndex - 1);
        restartAutoSlide();
    });

    document.getElementById('studio-next-btn')?.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        selectImage(activeIndex + 1);
        restartAutoSlide();
    });

    function openLightbox() {
        if (!modal) return;
        selectImage(activeIndex);
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.style.overflow = 'hidden';
    }

    function closeLightbox() {
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.style.overflow = '';
    }

    stage.addEventListener('click', (e) => {
        if (e.target.closest('button')) return;
        openLightbox();
    });

    document.getElementById('studio-fullscreen-btn')?.addEventListener('click', (e) => {
        e.stopPropagation();
        openLightbox();
    });
    document.getElementById('lightbox-close-btn')?.addEventListener('click', closeLightbox);
    document.getElementById('lightbox-prev-btn')?.addEventListener('click', () => selectImage(activeIndex - 1));
    document.getElementById('lightbox-next-btn')?.addEventListener('click', () => selectImage(activeIndex + 1));

    modal?.addEventListener('click', (e) => {
        if (e.target === modal) closeLightbox();
    });

    document.addEventListener('keydown', (e) => {
        if (!modal || modal.classList.contains('hidden')) return;
        if (e.key === 'Escape') closeLightbox();
        if (e.key === 'ArrowLeft' && gallery.length > 1) selectImage(activeIndex - 1);
        if (e.key === 'ArrowRight' && gallery.length > 1) selectImage(activeIndex + 1);
    });

    viewer.addEventListener('mouseenter', () => { isHovered = true; });
    viewer.addEventListener('mouseleave', () => { isHovered = false; });
    thumbList?.addEventListener('mouseenter', () => { isHovered = true; });
    thumbList?.addEventListener('mouseleave', () => { isHovered = false; });

    restartAutoSlide();
})();
</script>
@endpush
