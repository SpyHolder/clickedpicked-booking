@php
    $images = $room->images ?? collect();
    $hasPhotos = $images->isNotEmpty();
    $slideCount = $images->count();
    $frameClass = $frameClass ?? '';
    $photoAltBase = $room->cabang_label . ' — ' . $room->nama_room;
    $slides = $hasPhotos
        ? $images->map(fn ($img) => [
            'url' => $img->publicUrl(),
            'alt' => $img->keterangan ? ($photoAltBase . ' (' . $img->keterangan . ')') : $photoAltBase,
            'isClient' => true,
        ])->values()
        : collect([[
            'url' => asset($standIn['src']),
            'alt' => $standIn['alt'],
            'isClient' => false,
        ]]);
@endphp

<div class="relative aspect-[4/3] w-full overflow-hidden bg-[#faf7f1] {{ $frameClass }}"
    @if ($slideCount > 1) data-room-slider data-slide-count="{{ $slideCount }}" @endif>
    <a href="{{ $targetUrl }}"
        class="img-skeleton m-zoom {{ $hasPhotos ? 'm-zoom--fit' : '' }} relative block h-full w-full">
        @foreach ($slides as $sIdx => $slide)
            <img src="{{ $slide['url'] }}"
                alt="{{ $slide['alt'] }}"
                width="960" height="720"
                loading="{{ $sIdx === 0 ? 'lazy' : 'eager' }}"
                decoding="async"
                data-slide-item="{{ $sIdx }}"
                data-source="{{ $slide['isClient'] ? 'client' : 'stand-in' }}"
                data-subject="{{ $slide['isClient'] ? 'room' : 'stand-in' }}"
                class="absolute inset-0 h-full w-full {{ $sIdx === 0 ? 'opacity-100 z-[1]' : 'opacity-0 pointer-events-none z-0' }}">
        @endforeach
    </a>

    @if ($slideCount > 1)
        <span data-slide-counter
            class="pointer-events-none absolute right-2.5 top-2.5 z-10 rounded-full bg-[#181715]/75 px-2.5 py-0.5 font-mono text-[10px] font-semibold text-white tabular-nums backdrop-blur-xs">
            1 / {{ $slideCount }}
        </span>

        <button type="button" data-slide-prev
            class="absolute left-2.5 top-1/2 z-10 -translate-y-1/2 flex h-8 w-8 items-center justify-center rounded-full border border-[var(--line)] bg-white/90 text-[#181715] shadow-xs transition hover:border-[#7b2631] hover:bg-[#7b2631] hover:text-white cursor-pointer"
            aria-label="Foto sebelumnya untuk {{ $room->nama_room }}">
            <i class="fa-solid fa-chevron-left text-[11px]" aria-hidden="true"></i>
        </button>

        <button type="button" data-slide-next
            class="absolute right-2.5 top-1/2 z-10 -translate-y-1/2 flex h-8 w-8 items-center justify-center rounded-full border border-[var(--line)] bg-white/90 text-[#181715] shadow-xs transition hover:border-[#7b2631] hover:bg-[#7b2631] hover:text-white cursor-pointer"
            aria-label="Foto berikutnya untuk {{ $room->nama_room }}">
            <i class="fa-solid fa-chevron-right text-[11px]" aria-hidden="true"></i>
        </button>

        <div class="absolute bottom-2.5 left-1/2 z-10 flex -translate-x-1/2 items-center gap-1.5 rounded-full bg-[#181715]/55 px-2.5 py-1 backdrop-blur-xs">
            @foreach ($slides as $sIdx => $slide)
                <button type="button" data-slide-dot="{{ $sIdx }}"
                    class="h-2 rounded-full transition-all cursor-pointer {{ $sIdx === 0 ? 'w-4 bg-white' : 'w-2 bg-white/55 hover:bg-white/85' }}"
                    aria-label="Pilih foto {{ $sIdx + 1 }} dari {{ $slideCount }}"></button>
            @endforeach
        </div>
    @endif
</div>

@once
@push('scripts')
<script>
(function () {
    document.querySelectorAll('[data-room-slider]').forEach((slider) => {
        const slides = Array.from(slider.querySelectorAll('[data-slide-item]'));
        const dots = Array.from(slider.querySelectorAll('[data-slide-dot]'));
        const counter = slider.querySelector('[data-slide-counter]');
        const prevBtn = slider.querySelector('[data-slide-prev]');
        const nextBtn = slider.querySelector('[data-slide-next]');
        if (slides.length < 2) return;

        let index = 0;
        let autoTimer = null;

        function goTo(nextIdx) {
            index = ((nextIdx % slides.length) + slides.length) % slides.length;
            slides.forEach((img, i) => {
                const active = i === index;
                img.classList.toggle('opacity-100', active);
                img.classList.toggle('z-[1]', active);
                img.classList.toggle('opacity-0', !active);
                img.classList.toggle('pointer-events-none', !active);
                img.classList.toggle('z-0', !active);
            });
            dots.forEach((dot, i) => {
                const active = i === index;
                dot.classList.toggle('w-4', active);
                dot.classList.toggle('bg-white', active);
                dot.classList.toggle('w-2', !active);
                dot.classList.toggle('bg-white/55', !active);
            });
            if (counter) {
                counter.textContent = `${index + 1} / ${slides.length}`;
            }
        }

        function stopAuto() {
            if (autoTimer) {
                clearInterval(autoTimer);
                autoTimer = null;
            }
        }

        function startAuto() {
            stopAuto();
            autoTimer = setInterval(() => goTo(index + 1), 4000);
        }

        prevBtn?.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            goTo(index - 1);
            startAuto();
        });

        nextBtn?.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            goTo(index + 1);
            startAuto();
        });

        dots.forEach((dot) => {
            dot.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                const target = Number(dot.getAttribute('data-slide-dot') || 0);
                goTo(target);
                startAuto();
            });
        });

        slider.addEventListener('mouseenter', stopAuto);
        slider.addEventListener('mouseleave', startAuto);
        slider.addEventListener('focusin', stopAuto);
        slider.addEventListener('focusout', startAuto);

        startAuto();
    });
})();
</script>
@endpush
@endonce
