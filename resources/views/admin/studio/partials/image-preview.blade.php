@php
    $inputId = $inputId ?? 'image';
    $keteranganId = $keteranganId ?? 'keterangan';
    $previewPrefix = $previewPrefix ?? 'studio_img_preview';
    $isRequired = $isRequired ?? false;
    $labelText = $labelText ?? ($isRequired ? 'Pilih Gambar *' : 'Foto Ruangan (opsional)');
@endphp

<div class="space-y-3" data-studio-image-uploader="{{ $previewPrefix }}">
    <div>
        <label for="{{ $inputId }}" class="field-label text-xs">{{ $labelText }}</label>
        <input id="{{ $inputId }}" type="file" name="image" accept="image/jpeg,image/png,image/webp"
            @required($isRequired)
            class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-[#172033] hover:file:bg-slate-200 cursor-pointer">
        <p class="mt-1 text-[11px] text-slate-500">Format JPG, PNG, atau WEBP (maks. 5 MB). Ditampilkan di Beranda dalam rasio <strong>4:3</strong>.</p>
        @error('image')
            <p class="field-error">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="{{ $keteranganId }}" class="field-label text-xs">Keterangan Foto <span class="font-normal text-slate-400">(opsional)</span></label>
        <input id="{{ $keteranganId }}" type="text" name="keterangan" value="{{ old('keterangan') }}" maxlength="100"
            placeholder="Contoh: Tampak sudut backdrop utama"
            class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
        @error('keterangan')
            <p class="field-error">{{ $message }}</p>
        @enderror
    </div>

    {{-- Preview Rasio 4:3 Persis Landing Page + Pengatur Zoom Frontend --}}
    <div class="rounded-xl border border-slate-200 bg-[#fbf8f2] p-3 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="whitespace-nowrap text-[11px] font-bold uppercase tracking-wider text-slate-500">
                Preview 4:3 (Beranda)
            </span>
            <div class="flex items-center gap-2.5 whitespace-nowrap">
                <span id="{{ $previewPrefix }}_meta" class="hidden font-mono text-[11px] text-slate-500"></span>
                <button type="button" id="{{ $previewPrefix }}_reset"
                    class="hidden text-[11px] font-bold text-[#7b2631] hover:underline cursor-pointer">
                    Hapus
                </button>
            </div>
        </div>

        <div id="{{ $previewPrefix }}_stage"
            class="mx-auto max-w-sm overflow-hidden rounded-2xl border border-[#ded8cc] bg-[#faf7f1] aspect-[4/3] relative select-none touch-none">
            <img id="{{ $previewPrefix }}_img" alt="Preview foto studio rasio 4:3" draggable="false"
                class="hidden h-full w-full select-none object-contain transition-transform duration-150 ease-out">
            <div id="{{ $previewPrefix }}_empty"
                class="flex h-full w-full flex-col items-center justify-center gap-1.5 px-4 text-center text-slate-400">
                <i class="fa-regular fa-image text-2xl" aria-hidden="true"></i>
                <p class="text-xs font-semibold text-slate-500">Belum ada gambar dipilih</p>
                <p class="text-[11px]">Area ini menyesuaikan tampilan utuh 4:3 pada kartu Beranda &amp; Katalog Studio.</p>
            </div>
        </div>

        {{-- Kontrol Zoom & Fit (Frontend Canvas) --}}
        <div id="{{ $previewPrefix }}_controls" class="hidden space-y-2 rounded-lg border border-slate-200 bg-white p-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="inline-flex rounded-md border border-slate-200 bg-slate-50 p-0.5 text-[11px] font-bold">
                    <button type="button" id="{{ $previewPrefix }}_fit_contain"
                        class="rounded px-2.5 py-1 bg-[#172033] text-white cursor-pointer">
                        Fit Utuh
                    </button>
                    <button type="button" id="{{ $previewPrefix }}_fit_cover"
                        class="rounded px-2.5 py-1 text-slate-600 hover:text-[#172033] cursor-pointer">
                        Penuh 4:3
                    </button>
                </div>

                <div class="flex items-center gap-1.5">
                    <button type="button" id="{{ $previewPrefix }}_zoom_out"
                        class="flex h-6 w-6 items-center justify-center rounded border border-slate-200 text-[10px] text-[#172033] hover:bg-slate-50 cursor-pointer"
                        aria-label="Perkecil preview">
                        <i class="fa-solid fa-minus" aria-hidden="true"></i>
                    </button>
                    <input id="{{ $previewPrefix }}_zoom" type="range" min="100" max="250" step="5" value="100"
                        class="h-1.5 w-24 cursor-pointer accent-[#7b2631]" aria-label="Atur zoom preview foto">
                    <button type="button" id="{{ $previewPrefix }}_zoom_in"
                        class="flex h-6 w-6 items-center justify-center rounded border border-slate-200 text-[10px] text-[#172033] hover:bg-slate-50 cursor-pointer"
                        aria-label="Perbesar preview">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i>
                    </button>
                    <span id="{{ $previewPrefix }}_zoom_val" class="w-10 text-center font-mono text-[11px] font-bold text-[#172033]">100%</span>
                    <button type="button" id="{{ $previewPrefix }}_frame_reset"
                        class="text-[11px] font-bold text-[#7b2631] hover:underline ml-1 cursor-pointer">
                        Reset
                    </button>
                </div>
            </div>
            <p class="text-[10px] text-slate-500">
                Geser foto di kotak preview jika sudah di-zoom atau mode Penuh 4:3 untuk memilih titik fokus.
            </p>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
(function () {
    document.querySelectorAll('[data-studio-image-uploader]').forEach((wrap) => {
        const prefix = wrap.getAttribute('data-studio-image-uploader');
        const input = wrap.querySelector('input[type="file"]');
        const form = wrap.closest('form');
        const stage = document.getElementById(prefix + '_stage');
        const img = document.getElementById(prefix + '_img');
        const empty = document.getElementById(prefix + '_empty');
        const meta = document.getElementById(prefix + '_meta');
        const resetBtn = document.getElementById(prefix + '_reset');
        const controls = document.getElementById(prefix + '_controls');
        const fitContainBtn = document.getElementById(prefix + '_fit_contain');
        const fitCoverBtn = document.getElementById(prefix + '_fit_cover');
        const zoomSlider = document.getElementById(prefix + '_zoom');
        const zoomVal = document.getElementById(prefix + '_zoom_val');
        const zoomInBtn = document.getElementById(prefix + '_zoom_in');
        const zoomOutBtn = document.getElementById(prefix + '_zoom_out');
        const frameResetBtn = document.getElementById(prefix + '_frame_reset');

        let objectUrl = null;
        let originalFile = null;
        let fitMode = 'contain';
        let zoomPct = 100;
        let panX = 0;
        let panY = 0;
        let isDragging = false;
        let startX = 0;
        let startY = 0;
        let originPanX = 0;
        let originPanY = 0;
        let submittingFramed = false;

        if (!input || !img || !empty || !stage) return;

        function maxPanBounds() {
            const w = stage.clientWidth || 320;
            const h = stage.clientHeight || 240;
            const scale = zoomPct / 100;
            if (fitMode === 'contain' && scale <= 1) {
                return { x: 0, y: 0 };
            }
            return {
                x: Math.max(40, (w * scale) / 2),
                y: Math.max(30, (h * scale) / 2),
            };
        }

        function renderPreview(immediate = false) {
            const scale = zoomPct / 100;
            const bounds = maxPanBounds();
            panX = bounds.x === 0 ? 0 : Math.min(bounds.x, Math.max(-bounds.x, panX));
            panY = bounds.y === 0 ? 0 : Math.min(bounds.y, Math.max(-bounds.y, panY));

            img.classList.toggle('object-contain', fitMode === 'contain');
            img.classList.toggle('object-cover', fitMode === 'cover');
            img.style.transition = immediate ? 'none' : '';
            img.style.transform = `translate3d(${panX}px, ${panY}px, 0) scale(${scale})`;

            if (zoomSlider) zoomSlider.value = String(zoomPct);
            if (zoomVal) zoomVal.textContent = zoomPct + '%';

            const canPan = fitMode === 'cover' || zoomPct > 100;
            stage.classList.toggle('cursor-grab', Boolean(originalFile) && canPan && !isDragging);
            stage.classList.toggle('cursor-grabbing', Boolean(originalFile) && canPan && isDragging);

            if (fitContainBtn && fitCoverBtn) {
                const isContain = fitMode === 'contain';
                fitContainBtn.className = isContain
                    ? 'rounded px-2.5 py-1 bg-[#172033] text-white cursor-pointer'
                    : 'rounded px-2.5 py-1 text-slate-600 hover:text-[#172033] cursor-pointer';
                fitCoverBtn.className = !isContain
                    ? 'rounded px-2.5 py-1 bg-[#172033] text-white cursor-pointer'
                    : 'rounded px-2.5 py-1 text-slate-600 hover:text-[#172033] cursor-pointer';
            }
        }

        function resetFraming() {
            fitMode = 'contain';
            zoomPct = 100;
            panX = 0;
            panY = 0;
            renderPreview(false);
        }

        function clearPreview() {
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
                objectUrl = null;
            }
            originalFile = null;
            input.value = '';
            img.classList.add('hidden');
            img.removeAttribute('src');
            empty.classList.remove('hidden');
            controls?.classList.add('hidden');
            if (meta) {
                meta.textContent = '';
                meta.classList.add('hidden');
            }
            resetBtn?.classList.add('hidden');
            resetFraming();
        }

        input.addEventListener('change', () => {
            if (submittingFramed) return;
            const file = input.files?.[0];
            if (!file) {
                clearPreview();
                return;
            }

            originalFile = file;
            resetFraming();
            if (objectUrl) URL.revokeObjectURL(objectUrl);
            objectUrl = URL.createObjectURL(file);

            img.onload = () => {
                if (meta) {
                    const kb = file.size >= 1024 * 1024
                        ? (file.size / (1024 * 1024)).toFixed(1) + ' MB'
                        : Math.max(1, Math.round(file.size / 1024)) + ' KB';
                    meta.textContent = `${img.naturalWidth}×${img.naturalHeight} px · ${kb}`;
                    meta.classList.remove('hidden');
                }
            };

            img.src = objectUrl;
            img.classList.remove('hidden');
            empty.classList.add('hidden');
            controls?.classList.remove('hidden');
            resetBtn?.classList.remove('hidden');
        });

        fitContainBtn?.addEventListener('click', () => { fitMode = 'contain'; renderPreview(false); });
        fitCoverBtn?.addEventListener('click', () => { fitMode = 'cover'; renderPreview(false); });
        zoomSlider?.addEventListener('input', (e) => { zoomPct = Number(e.target.value); renderPreview(false); });
        zoomInBtn?.addEventListener('click', () => { zoomPct = Math.min(250, zoomPct + 15); renderPreview(false); });
        zoomOutBtn?.addEventListener('click', () => { zoomPct = Math.max(100, zoomPct - 15); renderPreview(false); });
        frameResetBtn?.addEventListener('click', resetFraming);
        resetBtn?.addEventListener('click', clearPreview);

        stage.addEventListener('pointerdown', (e) => {
            if (!originalFile || (fitMode === 'contain' && zoomPct <= 100)) return;
            isDragging = true;
            startX = e.clientX;
            startY = e.clientY;
            originPanX = panX;
            originPanY = panY;
            stage.setPointerCapture?.(e.pointerId);
            renderPreview(true);
        });

        stage.addEventListener('pointermove', (e) => {
            if (!isDragging) return;
            panX = originPanX + (e.clientX - startX);
            panY = originPanY + (e.clientY - startY);
            renderPreview(true);
        });

        function stopDrag(e) {
            if (!isDragging) return;
            isDragging = false;
            stage.releasePointerCapture?.(e.pointerId);
            renderPreview(false);
        }

        stage.addEventListener('pointerup', stopDrag);
        stage.addEventListener('pointercancel', stopDrag);

        form?.addEventListener('submit', (e) => {
            const isCustomFramed = Boolean(originalFile) && (fitMode !== 'contain' || zoomPct !== 100 || panX !== 0 || panY !== 0);
            if (!isCustomFramed || submittingFramed || !img.naturalWidth || typeof DataTransfer === 'undefined') {
                return;
            }

            e.preventDefault();

            const outW = 1200;
            const outH = 900;
            const canvas = document.createElement('canvas');
            canvas.width = outW;
            canvas.height = outH;
            const ctx = canvas.getContext('2d');
            if (!ctx || !canvas.toBlob) {
                submittingFramed = true;
                form.submit();
                return;
            }

            ctx.fillStyle = '#faf7f1';
            ctx.fillRect(0, 0, outW, outH);

            const stageW = stage.clientWidth || outW;
            const stageH = stage.clientHeight || outH;
            const normX = panX / stageW;
            const normY = panY / stageH;

            const baseScale = fitMode === 'cover'
                ? Math.max(outW / img.naturalWidth, outH / img.naturalHeight)
                : Math.min(outW / img.naturalWidth, outH / img.naturalHeight);
            const scale = zoomPct / 100;
            const drawW = img.naturalWidth * baseScale * scale;
            const drawH = img.naturalHeight * baseScale * scale;
            const centerX = outW / 2 + normX * outW;
            const centerY = outH / 2 + normY * outH;

            ctx.drawImage(img, centerX - drawW / 2, centerY - drawH / 2, drawW, drawH);

            const allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
            const outMime = allowedMimes.includes(originalFile.type) ? originalFile.type : 'image/jpeg';

            canvas.toBlob((blob) => {
                if (blob) {
                    const dt = new DataTransfer();
                    dt.items.add(new File([blob], originalFile.name, { type: outMime }));
                    input.files = dt.files;
                }
                submittingFramed = true;
                form.submit();
            }, outMime, 0.92);
        });
    });
})();
</script>
@endpush
@endonce
