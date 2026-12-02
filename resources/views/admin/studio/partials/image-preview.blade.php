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

    {{-- Preview Rasio 4:3 Persis Landing Page --}}
    <div class="rounded-xl border border-slate-200 bg-[#fbf8f2] p-3">
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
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

        <div class="mx-auto max-w-sm overflow-hidden rounded-2xl border border-[#ded8cc] bg-slate-100 aspect-[4/3] relative">
            <img id="{{ $previewPrefix }}_img" alt="Preview foto studio rasio 4:3"
                class="hidden h-full w-full object-cover">
            <div id="{{ $previewPrefix }}_empty"
                class="flex h-full w-full flex-col items-center justify-center gap-1.5 px-4 text-center text-slate-400">
                <i class="fa-regular fa-image text-2xl" aria-hidden="true"></i>
                <p class="text-xs font-semibold text-slate-500">Belum ada gambar dipilih</p>
                <p class="text-[11px]">Area ini menyesuaikan crop 4:3 pada kartu Beranda &amp; Katalog Studio.</p>
            </div>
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
        const img = document.getElementById(prefix + '_img');
        const empty = document.getElementById(prefix + '_empty');
        const meta = document.getElementById(prefix + '_meta');
        const resetBtn = document.getElementById(prefix + '_reset');
        let objectUrl = null;

        if (!input || !img || !empty) return;

        function clearPreview() {
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
                objectUrl = null;
            }
            input.value = '';
            img.classList.add('hidden');
            img.removeAttribute('src');
            empty.classList.remove('hidden');
            if (meta) {
                meta.textContent = '';
                meta.classList.add('hidden');
            }
            if (resetBtn) resetBtn.classList.add('hidden');
        }

        input.addEventListener('change', () => {
            const file = input.files?.[0];
            if (!file) {
                clearPreview();
                return;
            }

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
            if (resetBtn) resetBtn.classList.remove('hidden');
        });

        resetBtn?.addEventListener('click', clearPreview);
    });
})();
</script>
@endpush
@endonce
