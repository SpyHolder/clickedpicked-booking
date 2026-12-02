@extends('layouts.admin')
@section('title', 'Pengaturan Studio')
@section('content')
@php
    $hasQris = !empty($qrisImage);
    $qrisUrl = $hasQris
        ? (str_starts_with($qrisImage, 'http') ? $qrisImage : asset('storage/' . $qrisImage))
        : null;
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold uppercase tracking-widest text-[#7b2631]">Master Data · Konfigurasi</p>
            <h1 class="mt-0.5 text-2xl font-black tracking-tight text-[#172033]">Pengaturan QRIS &amp; Template WhatsApp</h1>
            <p class="mt-1 text-xs text-slate-500">
                Kelola gambar QRIS pembayaran studio dan format pesan WhatsApp untuk pelanggan tanpa perlu mengubah kode.
            </p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" class="grid gap-6 lg:grid-cols-12">
        @csrf
        @method('PUT')

        {{-- Kolom Kiri (5 cols): QRIS Pembayaran Studio --}}
        <div class="lg:col-span-5">
            <div class="rounded-lg border border-slate-200 bg-white p-5 space-y-5">
                <div class="border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-black text-[#172033]">
                        <i class="fa-solid fa-qrcode mr-1.5 text-[#7b2631]" aria-hidden="true"></i> Gambar QRIS Pembayaran
                    </h2>
                    <p class="mt-1 text-xs text-slate-500">
                        Gambar ini akan tampil pada Langkah 3 Wizard Booking saat pelanggan melakukan pembayaran sesi studio.
                    </p>
                </div>

                {{-- Pratinjau QRIS Saat Ini / Baru --}}
                <div class="flex flex-col items-center rounded-lg border border-slate-200 bg-[#fbf8f2] p-5 text-center">
                    <div class="flex h-56 w-56 items-center justify-center overflow-hidden rounded-md border border-slate-200 bg-white p-3">
                        <img id="qris-preview-img"
                            src="{{ $qrisUrl ?? '' }}"
                            alt="QRIS Clicked Picked Studios"
                            class="{{ $qrisUrl ? '' : 'hidden' }} h-full w-full object-contain">

                        <div id="qris-empty-state" class="{{ $qrisUrl ? 'hidden' : '' }} flex flex-col items-center justify-center text-slate-400">
                            <i class="fa-solid fa-qrcode text-4xl" aria-hidden="true"></i>
                            <span class="mt-2.5 text-xs font-semibold text-slate-600">Belum ada QRIS diunggah</span>
                            <span class="mt-0.5 text-[11px] text-slate-400">Halaman bayar menampilkan placeholder</span>
                        </div>
                    </div>
                    <p id="qris-filename-hint" class="mt-2.5 text-[11px] text-slate-500">
                        {{ $hasQris ? 'QRIS aktif tersimpan di server' : 'Unggah foto/gambar kode QRIS resmi studio' }}
                    </p>
                </div>

                <div>
                    <label for="qris_image" class="field-label text-xs">Unggah / Ganti Gambar QRIS (JPG, PNG, WEBP · maks. 2 MB)</label>
                    <input id="qris_image" type="file" name="qris_image" accept="image/jpeg,image/png,image/webp"
                        class="field-input bg-white text-xs file:mr-3 file:rounded file:border-0 file:bg-[#172033] file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-white hover:file:bg-[#7b2631]">
                    @error('qris_image')
                        <p class="field-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                @if ($hasQris)
                    <label class="flex items-center gap-2.5 rounded-md border border-red-200 bg-red-50/50 px-3.5 py-2.5 text-xs font-semibold text-red-800 cursor-pointer">
                        <input type="checkbox" name="remove_qris" value="1" class="rounded border-red-300 text-red-700 focus:ring-red-600">
                        <span>Hapus gambar QRIS aktif (kembalikan ke placeholder)</span>
                    </label>
                @endif
            </div>
        </div>

        {{-- Kolom Kanan (7 cols): Template Pesan WhatsApp --}}
        <div class="lg:col-span-7">
            <div class="rounded-lg border border-slate-200 bg-white p-5 space-y-5">
                <div class="border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-black text-[#172033]">
                        <i class="fa-brands fa-whatsapp mr-1.5 text-emerald-700" aria-hidden="true"></i> Template Pesan WhatsApp
                    </h2>
                    <p class="mt-1 text-xs text-slate-500">
                        Sesuaikan redaksi pesan otomatis maupun pesan siap kirim. Pertahankan placeholder bertanda kurung kurawal agar data terisi otomatis.
                    </p>
                </div>

                <div class="space-y-4">
                    @foreach ($templates as $key => $tpl)
                        <div class="rounded-md border border-slate-200 bg-[#fbf8f2]/60 p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                                <label for="{{ $key }}" class="text-xs font-bold text-[#172033]">
                                    {{ $tpl['label'] }} *
                                </label>
                                <div class="flex flex-wrap gap-1">
                                    @foreach ($tpl['placeholders'] as $ph)
                                        <code class="rounded bg-white border border-slate-200 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-[#7b2631]">{{ $ph }}</code>
                                    @endforeach
                                </div>
                            </div>
                            <textarea id="{{ $key }}" name="{{ $key }}" rows="3" maxlength="1000" required
                                class="field-input bg-white text-xs leading-relaxed">{{ old($key, $tpl['value']) }}</textarea>
                            @error($key)
                                <p class="field-error" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-slate-100 pt-4">
                    <button type="submit"
                        class="rounded-md bg-[#7b2631] px-5 py-2.5 text-xs font-bold text-white transition hover:bg-[#9c2e3c] cursor-pointer">
                        <i class="fa-solid fa-floppy-disk mr-1.5" aria-hidden="true"></i> Simpan Pengaturan
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('qris_image')?.addEventListener('change', function () {
    const file = this.files?.[0];
    const previewImg = document.getElementById('qris-preview-img');
    const emptyState = document.getElementById('qris-empty-state');
    const hint = document.getElementById('qris-filename-hint');
    if (!file || !previewImg) return;

    const reader = new FileReader();
    reader.onload = function (e) {
        previewImg.src = e.target?.result || '';
        previewImg.classList.remove('hidden');
        emptyState?.classList.add('hidden');
        if (hint) {
            hint.textContent = 'Pratinjau baru: ' + file.name + ' (belum disimpan)';
        }
    };
    reader.readAsDataURL(file);
});
</script>
@endpush
