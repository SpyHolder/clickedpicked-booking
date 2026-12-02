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
            <h1 class="mt-0.5 text-2xl font-black tracking-tight text-[#172033]">Pengaturan QRIS, WhatsApp &amp; Google Drive</h1>
            <p class="mt-1 text-xs text-slate-500">
                Hubungkan Google Drive studio untuk upload otomatis hasil edit foto, serta kelola gambar QRIS dan template pesan WhatsApp pelanggan.
            </p>
        </div>
    </div>

    {{-- Integrasi Google Drive (form OAuth & putuskan koneksi berada di luar form pengaturan utama) --}}
    <div id="google-drive-integration" class="rounded-lg border border-slate-200 bg-white p-5 space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-widest text-[#7b2631]">Penyimpanan Cloud · Otomatis</p>
                <h2 class="mt-0.5 text-base font-black text-[#172033]">
                    <i class="fa-brands fa-google-drive mr-1.5 text-[#7b2631]" aria-hidden="true"></i> Integrasi Google Drive (Hasil Edit Foto)
                </h2>
                <p class="mt-1 text-xs text-slate-500">
                    Saat terhubung, setiap foto hasil edit yang diunggah admin otomatis dimasukkan ke subfolder pelanggan di Google Drive dan link dibagikan ke WhatsApp.
                </p>
            </div>

            @if ($driveStatus['configured'] && $driveStatus['mode'] === 'oauth')
                <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    <span>Terhubung (OAuth 2.0){{ $driveStatus['email'] ? ' · ' . $driveStatus['email'] : '' }}</span>
                </span>
            @elseif ($driveStatus['configured'] && $driveStatus['mode'] === 'service_account')
                <span class="inline-flex items-center gap-1.5 rounded-full border border-sky-200 bg-sky-50 px-3 py-1 text-xs font-bold text-sky-700">
                    <i class="fa-solid fa-server" aria-hidden="true"></i>
                    <span>Terhubung (Service Account){{ $driveStatus['email'] ? ' · ' . $driveStatus['email'] : '' }}</span>
                </span>
            @else
                <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-xs font-bold text-amber-800">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    <span>Belum Terhubung · Mode Penyimpanan Lokal</span>
                </span>
            @endif
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div class="rounded-md border border-slate-200 bg-[#fbf8f2] p-4 space-y-2">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Folder Induk Hasil Edit (Publik via Link)</p>
                <form method="POST" action="{{ route('admin.settings.google-drive.edited-folder') }}" class="flex flex-wrap items-center gap-2">
                    @csrf
                    @method('PATCH')
                    <input type="text" name="google_drive_folder_id" value="{{ old('google_drive_folder_id', $driveFolderId) }}"
                        placeholder="Tempel ID atau link folder Drive Hasil Edit..."
                        class="flex-1 min-w-[180px] rounded bg-white px-2.5 py-1.5 text-xs font-mono text-[#172033] border border-slate-300 focus:border-[#7b2631] focus:outline-none">
                    <button type="submit"
                        class="shrink-0 rounded-md bg-[#172033] px-3 py-1.5 text-xs font-bold text-white hover:bg-[#7b2631] cursor-pointer">
                        Simpan
                    </button>
                </form>
                <p class="text-[11px] text-slate-500">
                    Subfolder hasil edit dibuat dengan format <code>ED-XXXX - Nama Pelanggan</code> dan dibagikan ke WhatsApp (kosongkan untuk fallback <code>.env</code>).
                    @if ($driveFolderId !== '')
                        <a href="https://drive.google.com/drive/folders/{{ $driveFolderId }}" target="_blank" rel="noopener noreferrer" class="ml-1 font-bold text-[#7b2631] hover:underline">Buka Folder Hasil Edit</a>
                    @endif
                </p>
            </div>

            <div class="rounded-md border border-slate-200 bg-[#fbf8f2] p-4 space-y-2">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Folder Induk Foto Mentah / Raw Studio (Private)</p>
                <form method="POST" action="{{ route('admin.settings.google-drive.raw-folder') }}" class="flex flex-wrap items-center gap-2">
                    @csrf
                    @method('PATCH')
                    <input type="text" name="google_drive_raw_folder_id" value="{{ old('google_drive_raw_folder_id', $driveRawFolderId) }}"
                        placeholder="Tempel ID atau link folder Drive Raw..."
                        class="flex-1 min-w-[180px] rounded bg-white px-2.5 py-1.5 text-xs font-mono text-[#172033] border border-slate-300 focus:border-[#7b2631] focus:outline-none">
                    <button type="submit"
                        class="shrink-0 rounded-md bg-[#172033] px-3 py-1.5 text-xs font-bold text-white hover:bg-[#7b2631] cursor-pointer">
                        Simpan
                    </button>
                </form>
                <p class="text-[11px] text-slate-500">
                    Dipisah dari folder hasil edit. Otomatis tersusun bertingkat: <code>Room / DD-MM-YYYY / Nama Client - BK-XXXX</code> (<strong>private</strong>) untuk galeri QR khusus sesi masing-masing.
                    @if ($driveRawFolderId !== '')
                        <a href="https://drive.google.com/drive/folders/{{ $driveRawFolderId }}" target="_blank" rel="noopener noreferrer" class="ml-1 font-bold text-[#7b2631] hover:underline">Buka Folder Raw</a>
                    @endif
                </p>
            </div>
        </div>

        <div class="rounded-md border border-slate-200 bg-[#fbf8f2] p-4 space-y-2">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Authorized Redirect URI (Google Cloud Console)</p>
            <div class="flex items-center gap-2">
                <code id="drive-redirect-uri-text" class="flex-1 rounded bg-white px-2 py-1 text-xs font-mono text-[#172033] border border-slate-200 break-all">{{ $driveRedirectUri }}</code>
                <button type="button" id="copy-drive-redirect-btn"
                    class="shrink-0 rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-bold text-[#172033] transition hover:bg-slate-50 cursor-pointer"
                    title="Salin Redirect URI">
                    <i class="fa-regular fa-copy" aria-hidden="true"></i>
                    <span id="copy-drive-redirect-label" class="ml-1">Salin</span>
                </button>
            </div>
            <p class="text-[11px] text-slate-500">Pastikan URI di atas terdaftar persis pada Authorized redirect URIs di OAuth 2.0 Client Google Cloud Console Anda.</p>
        </div>

        @if (!$driveStatus['has_client_config'])
            <div class="rounded-md border border-amber-200 bg-amber-50/70 px-4 py-3 text-xs text-amber-900">
                <p class="font-bold"><i class="fa-solid fa-circle-info mr-1.5" aria-hidden="true"></i> Kredensial OAuth Client Belum Diisi</p>
                <p class="mt-1 leading-relaxed text-amber-800">
                    Isi <code>GOOGLE_DRIVE_CLIENT_ID</code> dan <code>GOOGLE_DRIVE_CLIENT_SECRET</code> pada file <code>.env</code> server, lalu muat ulang halaman ini untuk mengaktifkan tombol <strong>Hubungkan Google Drive</strong>.
                </p>
            </div>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
            <p class="text-xs text-slate-500">
                @if ($driveStatus['configured'])
                    Queue worker (<code>php artisan queue:work</code>) harus berjalan di server agar antrean unggahan background langsung diproses.
                @else
                    Selama Google Drive belum terhubung, foto hasil edit tetap tersimpan aman di penyimpanan lokal server.
                @endif
            </p>

            <div class="flex flex-wrap items-center gap-2.5">
                @if ($driveStatus['has_client_config'])
                    <a href="{{ route('admin.settings.google-drive.connect') }}"
                        class="inline-flex items-center gap-2 rounded-md {{ $driveStatus['configured'] && $driveStatus['mode'] === 'oauth' ? 'border border-slate-300 bg-white text-[#172033] hover:bg-slate-50' : 'bg-[#7b2631] text-white hover:bg-[#9c2e3c]' }} px-4 py-2 text-xs font-bold transition">
                        <i class="fa-brands fa-google-drive" aria-hidden="true"></i>
                        <span>{{ $driveStatus['configured'] && $driveStatus['mode'] === 'oauth' ? 'Hubungkan Ulang Akun Google' : 'Hubungkan Google Drive' }}</span>
                    </a>
                @endif

                @if ($driveStatus['configured'] && $driveStatus['mode'] === 'oauth')
                    <form method="POST" action="{{ route('admin.settings.google-drive.disconnect') }}"
                        onsubmit="return confirm('Putuskan koneksi Google Drive dari panel admin ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 rounded-md border border-red-200 bg-red-50 px-3.5 py-2 text-xs font-bold text-red-700 transition hover:bg-red-100 cursor-pointer">
                            <i class="fa-solid fa-link-slash" aria-hidden="true"></i>
                            <span>Putuskan Koneksi</span>
                        </button>
                    </form>
                @endif
            </div>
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

document.getElementById('copy-drive-redirect-btn')?.addEventListener('click', function () {
    const uriText = document.getElementById('drive-redirect-uri-text')?.textContent?.trim();
    const label = document.getElementById('copy-drive-redirect-label');
    if (!uriText || !navigator.clipboard) return;

    navigator.clipboard.writeText(uriText).then(() => {
        if (!label) return;
        label.textContent = 'Tersalin';
        setTimeout(() => { label.textContent = 'Salin'; }, 1800);
    });
});
</script>
@endpush
