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
        </div>
    </div>

    {{-- Integrasi Google Drive (form OAuth & putuskan koneksi berada di luar form pengaturan utama) --}}
    <div id="google-drive-integration" class="rounded-lg border border-slate-200 bg-white p-5 space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-widest text-[#7b2631]">Penyimpanan Cloud</p>
                <h2 class="mt-0.5 text-base font-black text-[#172033]">
                    <i class="fa-brands fa-google-drive mr-1.5 text-[#7b2631]" aria-hidden="true"></i> Integrasi Google Drive (Hasil Edit &amp; Foto Raw)
                </h2>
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
                        class="flex-1 min-w-0 rounded bg-white px-2.5 py-1.5 text-xs font-mono text-[#172033] border border-slate-300 focus:border-[#7b2631] focus:outline-none">
                    <button type="submit"
                        class="shrink-0 rounded-md bg-[#172033] px-3 py-1.5 text-xs font-bold text-white hover:bg-[#7b2631] cursor-pointer">
                        Simpan
                    </button>
                </form>
                <p class="text-[11px] text-slate-500">
                    Format subfolder: <code>ED-XXXX - Nama Pelanggan</code>.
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
                        class="flex-1 min-w-0 rounded bg-white px-2.5 py-1.5 text-xs font-mono text-[#172033] border border-slate-300 focus:border-[#7b2631] focus:outline-none">
                    <button type="submit"
                        class="shrink-0 rounded-md bg-[#172033] px-3 py-1.5 text-xs font-bold text-white hover:bg-[#7b2631] cursor-pointer">
                        Simpan
                    </button>
                </form>
                <p class="text-[11px] text-slate-500">
                    Struktur: <code>Room / DD-MM-YYYY / Nama Client - BK-XXXX</code> (private).
                    @if ($driveRawFolderId !== '')
                        <a href="https://drive.google.com/drive/folders/{{ $driveRawFolderId }}" target="_blank" rel="noopener noreferrer" class="ml-1 font-bold text-[#7b2631] hover:underline">Buka Folder Raw</a>
                    @endif
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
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

        <details class="rounded-md border border-slate-200 bg-[#fbf8f2] px-4 py-3 text-xs" @if(!$driveStatus['has_client_config']) open @endif>
            <summary class="cursor-pointer font-bold text-[#172033] select-none">
                <i class="fa-solid fa-gear mr-1.5 text-slate-500" aria-hidden="true"></i> Konfigurasi Teknis OAuth &amp; Server
            </summary>
            <div class="mt-3 space-y-3 border-t border-slate-200/80 pt-3">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Authorized Redirect URI (Google Cloud Console)</p>
                    <div class="mt-1.5 flex items-center gap-2">
                        <code id="drive-redirect-uri-text" class="flex-1 rounded bg-white px-2.5 py-1.5 text-xs font-mono text-[#172033] border border-slate-200 break-all">{{ $driveRedirectUri }}</code>
                        <button type="button" id="copy-drive-redirect-btn"
                            class="shrink-0 rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-bold text-[#172033] transition hover:bg-slate-50 cursor-pointer"
                            title="Salin Redirect URI">
                            <i class="fa-regular fa-copy" aria-hidden="true"></i>
                            <span id="copy-drive-redirect-label" class="ml-1">Salin</span>
                        </button>
                    </div>
                </div>

                @if (!$driveStatus['has_client_config'])
                    <div class="rounded-md border border-amber-200 bg-amber-50/80 px-3.5 py-2.5 text-amber-900">
                        <p class="font-bold"><i class="fa-solid fa-circle-info mr-1.5" aria-hidden="true"></i> Kredensial OAuth Client Belum Diisi</p>
                        <p class="mt-1 text-amber-800">
                            Isi <code>GOOGLE_DRIVE_CLIENT_ID</code> dan <code>GOOGLE_DRIVE_CLIENT_SECRET</code> pada file <code>.env</code> server, lalu muat ulang halaman.
                        </p>
                    </div>
                @endif

                <p class="text-[11px] text-slate-500">
                    Pastikan <code>php artisan queue:work</code> aktif di server untuk memproses unggahan background ke Google Drive.
                </p>
            </div>
        </details>
    </div>

    <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" class="grid gap-6 xl:grid-cols-12 items-start">
        @csrf
        @method('PUT')

        {{-- Kolom Kiri (5 cols): QRIS Pembayaran Studio --}}
        <div class="xl:col-span-5">
            <div class="rounded-lg border border-slate-200 bg-white p-5 space-y-5">
                <div class="border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-black text-[#172033]">
                        <i class="fa-solid fa-qrcode mr-1.5 text-[#7b2631]" aria-hidden="true"></i> Gambar QRIS Pembayaran
                    </h2>
                </div>

                {{-- Pratinjau QRIS Saat Ini / Baru --}}
                <div class="flex flex-col items-center rounded-lg border border-slate-200 bg-[#fbf8f2] p-5 text-center">
                    <div class="flex h-56 w-56 items-center justify-center overflow-hidden rounded-md border border-slate-200 bg-white p-3">
                        <img id="qris-preview-img"
                            @if ($qrisUrl) src="{{ $qrisUrl }}" @endif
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
        <div class="xl:col-span-7">
            <div class="rounded-lg border border-slate-200 bg-white p-5 space-y-5">
                <div class="border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-black text-[#172033]">
                        <i class="fa-brands fa-whatsapp mr-1.5 text-emerald-700" aria-hidden="true"></i> Template Pesan WhatsApp
                    </h2>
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

    {{-- Pengaturan Tampilan Hero Beranda (Teks & 4 Slot Foto) --}}
    @php
        $heroData = $hero ?? app(\App\Services\HeroSettingService::class)->get();
    @endphp
    <form id="hero-beranda" method="POST" action="{{ route('admin.settings.hero.update') }}" enctype="multipart/form-data"
        class="rounded-lg border border-slate-200 bg-white p-5 space-y-5">
        @csrf
        @method('PUT')

        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-widest text-[#7b2631]">Landing Page · Beranda</p>
                <h2 class="mt-0.5 text-base font-black text-[#172033]">
                    <i class="fa-solid fa-wand-magic-sparkles mr-1.5 text-[#7b2631]" aria-hidden="true"></i> Tampilan Hero Beranda (Kalimat &amp; Foto)
                </h2>
                <p class="mt-0.5 text-xs text-slate-500">Ubah judul, subjudul, tagline, tombol utama, dan 4 foto sorotan di bagian atas Beranda (4 foto ini juga otomatis tampil hitam-putih pada bagian Real Photostrip).</p>
            </div>
            <a href="{{ route('home') }}" target="_blank" rel="noopener noreferrer"
                class="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-[#172033] hover:bg-slate-50">
                <span>Lihat Beranda</span>
                <i class="fa-solid fa-arrow-up-right-from-square text-[10px]" aria-hidden="true"></i>
            </a>
        </div>

        {{-- Pengaturan Teks Hero --}}
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label for="hero_title_line_1" class="field-label text-xs">Judul Baris 1 *</label>
                <input id="hero_title_line_1" type="text" name="hero_title_line_1" maxlength="80" required
                    value="{{ old('hero_title_line_1', $heroData['title_line_1']) }}"
                    placeholder="Click the moment,"
                    class="field-input bg-white text-sm font-bold">
                @error('hero_title_line_1')
                    <p class="field-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="hero_title_line_2" class="field-label text-xs">Judul Baris 2 (Aksen Maroon) *</label>
                <input id="hero_title_line_2" type="text" name="hero_title_line_2" maxlength="80" required
                    value="{{ old('hero_title_line_2', $heroData['title_line_2']) }}"
                    placeholder="pick the memories."
                    class="field-input bg-white text-sm font-bold">
                @error('hero_title_line_2')
                    <p class="field-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="md:col-span-2">
                <label for="hero_subtitle" class="field-label text-xs">Subjudul Hero *</label>
                <textarea id="hero_subtitle" name="hero_subtitle" rows="2" maxlength="280" required
                    placeholder="Self-photo studio yang private, nyaman, dan bebas berekspresi."
                    class="field-input bg-white text-sm">{{ old('hero_subtitle', $heroData['subtitle']) }}</textarea>
                @error('hero_subtitle')
                    <p class="field-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="hero_tagline" class="field-label text-xs">Tagline Strip (Opsional)</label>
                <input id="hero_tagline" type="text" name="hero_tagline" maxlength="120"
                    value="{{ old('hero_tagline', $heroData['tagline']) }}"
                    placeholder="SELF PHOTO | PRIVATE SPACE | YOUR MOMENT"
                    class="field-input bg-white font-mono text-xs uppercase tracking-wider">
                @error('hero_tagline')
                    <p class="field-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="hero_cta_label" class="field-label text-xs">Teks Tombol Utama (CTA) *</label>
                <input id="hero_cta_label" type="text" name="hero_cta_label" maxlength="40" required
                    value="{{ old('hero_cta_label', $heroData['cta_label']) }}"
                    placeholder="Pesan Sekarang"
                    class="field-input bg-white text-sm font-semibold">
                @error('hero_cta_label')
                    <p class="field-error" role="alert">{{ $message }}</p>
                @enderror
            </div>
        </div>

        {{-- Pengaturan 4 Slot Foto Hero --}}
        <div class="border-t border-slate-100 pt-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-xs font-black uppercase tracking-wider text-[#172033]">Foto Visual Hero Beranda (Rasio 4:3)</p>
                <span class="text-[11px] text-slate-500">JPG, PNG, atau WEBP · maks. 5 MB per foto</span>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($heroData['images'] as $slot => $img)
                    <div class="flex flex-col justify-between rounded-lg border border-slate-200 bg-[#fbf8f2] p-3 space-y-2.5">
                        <div class="space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-[#172033]">{{ $img['label'] }}</span>
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $img['is_custom'] ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200/80 text-slate-600' }}">
                                    {{ $img['is_custom'] ? 'Kustom' : 'Default' }}
                                </span>
                            </div>

                            <div class="img-skeleton aspect-[4/3] w-full overflow-hidden rounded-lg border border-slate-200 bg-[#f4efe5]">
                                <img id="preview_{{ $img['key'] }}" src="{{ $img['url'] }}" alt="{{ $img['label'] }}"
                                    class="h-full w-full object-cover">
                            </div>
                        </div>

                        <div class="space-y-2">
                            <input id="{{ $img['key'] }}" type="file" name="{{ $img['key'] }}" accept="image/jpeg,image/png,image/webp"
                                data-hero-preview="preview_{{ $img['key'] }}"
                                class="block w-full rounded border border-slate-300 bg-white px-2 py-1.5 text-[11px] text-slate-600 file:mr-2 file:rounded file:border-0 file:bg-[#172033] file:px-2.5 file:py-1 file:text-[11px] file:font-bold file:text-white hover:file:bg-[#7b2631] cursor-pointer">
                            @error($img['key'])
                                <p class="field-error" role="alert">{{ $message }}</p>
                            @enderror

                            @if ($img['is_custom'])
                                <label class="flex items-center gap-2 rounded border border-red-200 bg-red-50/70 px-2.5 py-1.5 text-[11px] font-semibold text-red-800 cursor-pointer">
                                    <input type="checkbox" name="remove_{{ $img['key'] }}" value="1" class="rounded border-red-300 text-red-700 focus:ring-red-600">
                                    <span>Kembalikan ke default</span>
                                </label>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 border-t border-slate-100 pt-4">
            <button type="submit"
                class="rounded-md bg-[#7b2631] px-5 py-2.5 text-xs font-bold text-white transition hover:bg-[#9c2e3c] cursor-pointer">
                <i class="fa-solid fa-floppy-disk mr-1.5" aria-hidden="true"></i> Simpan Tampilan Hero Beranda
            </button>
        </div>
    </form>

    {{-- Developer Tools & Maintenance Artisan --}}
    @php
        $devToolActions = $devActions ?? app(\App\Services\AdminDeveloperToolsService::class)->actions();
        $diag = $devDiagnostics ?? app(\App\Services\AdminDeveloperToolsService::class)->diagnostics();
        $lastDevResult = session('dev_tool_result');
    @endphp
    <div id="developer-tools" class="rounded-lg border border-slate-200 bg-white p-5 space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-widest text-[#7b2631]">Sistem · Maintenance</p>
                <h2 class="mt-0.5 text-base font-black text-[#172033]">
                    <i class="fa-solid fa-terminal mr-1.5 text-[#7b2631]" aria-hidden="true"></i> Developer Tools (Cache, Migrasi &amp; Queue)
                </h2>
                <p class="mt-0.5 text-xs text-slate-500">Jalankan perintah perawatan Artisan yang aman langsung dari panel admin tanpa akses SSH.</p>
            </div>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-3 py-1 font-mono text-[11px] font-semibold text-slate-700">
                PHP {{ $diag['php_version'] }} · Laravel {{ $diag['laravel_version'] }}
            </span>
        </div>

        {{-- Ringkasan Diagnostik Runtime --}}
        <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4 text-xs">
            <div class="rounded-md border border-slate-200 bg-[#fbf8f2] px-3.5 py-2.5">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Environment</p>
                <p class="mt-1 font-mono font-bold text-[#172033]">
                    {{ strtoupper($diag['app_env']) }}
                    <span class="ml-1 rounded px-1.5 py-0.5 text-[10px] {{ $diag['app_debug'] ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' }}">
                        {{ $diag['app_debug'] ? 'DEBUG ON' : 'PROD' }}
                    </span>
                </p>
            </div>

            <div class="rounded-md border border-slate-200 bg-[#fbf8f2] px-3.5 py-2.5">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Status Cache &amp; OPcache</p>
                <p class="mt-1 font-mono font-bold text-[#172033]">
                    OPcache: <span class="{{ $diag['opcache_enabled'] ? 'text-emerald-700' : 'text-amber-700' }}">{{ $diag['opcache_enabled'] ? 'Aktif' : 'Mati' }}</span>
                    · Cfg: {{ $diag['config_cached'] ? 'On' : 'Off' }}
                </p>
            </div>

            <div class="rounded-md border border-slate-200 bg-[#fbf8f2] px-3.5 py-2.5">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Antrean ({{ $diag['queue_driver'] }})</p>
                <p class="mt-1 font-mono font-bold text-[#172033]">
                    {{ $diag['jobs_count'] ?? '—' }} antre ·
                    <span class="{{ ($diag['failed_jobs_count'] ?? 0) > 0 ? 'text-red-700' : 'text-emerald-700' }}">
                        {{ $diag['failed_jobs_count'] ?? '—' }} gagal
                    </span>
                </p>
            </div>

            <div class="rounded-md border border-slate-200 bg-[#fbf8f2] px-3.5 py-2.5">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Storage Link</p>
                <p class="mt-1 font-mono font-bold {{ $diag['storage_linked'] ? 'text-emerald-700' : 'text-red-700' }}">
                    {{ $diag['storage_linked'] ? 'Terhubung (public/storage)' : 'Belum Terhubung' }}
                </p>
            </div>
        </div>

        {{-- Output Terminal Perintah Terakhir --}}
        @if (is_array($lastDevResult) && !empty($lastDevResult['command']))
            <div class="rounded-lg border border-slate-800 bg-[#172033] p-4 text-xs">
                <div class="mb-2 flex items-center justify-between gap-2 border-b border-slate-700/80 pb-2 font-mono">
                    <span class="font-bold text-slate-200">$ php artisan {{ $lastDevResult['command'] }}</span>
                    <span class="rounded px-2 py-0.5 text-[10px] font-bold {{ !empty($lastDevResult['success']) ? 'bg-emerald-500/20 text-emerald-300' : 'bg-red-500/20 text-red-300' }}">
                        {{ !empty($lastDevResult['success']) ? 'OK' : 'ERROR' }}
                    </span>
                </div>
                <pre class="max-h-48 overflow-auto whitespace-pre-wrap font-mono text-[11px] leading-relaxed {{ !empty($lastDevResult['success']) ? 'text-emerald-300' : 'text-red-300' }}">{{ $lastDevResult['output'] ?? '' }}</pre>
            </div>
        @endif

        {{-- Daftar Tombol Aksi Artisan --}}
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($devToolActions as $actionKey => $act)
                <form method="POST" action="{{ route('admin.settings.dev-tools.run') }}"
                    @if (!empty($act['confirm'])) onsubmit="return confirm(@js($act['confirm']));" @endif
                    class="flex flex-col justify-between rounded-lg border border-slate-200 bg-[#fbf8f2]/70 p-3.5 space-y-3">
                    @csrf
                    <input type="hidden" name="action" value="{{ $actionKey }}">

                    <div>
                        <div class="flex items-center gap-2">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-white border border-slate-200 text-xs text-[#7b2631]">
                                <i class="fa-solid {{ $act['icon'] }}" aria-hidden="true"></i>
                            </span>
                            <h3 class="text-xs font-black text-[#172033] leading-snug">{{ $act['label'] }}</h3>
                        </div>
                        <code class="mt-2 inline-block rounded bg-white border border-slate-200 px-1.5 py-0.5 font-mono text-[10px] text-slate-600">
                            artisan {{ $act['command'] }}
                        </code>
                        <p class="mt-1.5 text-[11px] leading-relaxed text-slate-500">{{ $act['description'] }}</p>
                    </div>

                    <button type="submit"
                        class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-bold text-[#172033] transition hover:border-[#7b2631] hover:bg-[#7b2631] hover:text-white cursor-pointer">
                        Jalankan
                    </button>
                </form>
            @endforeach
        </div>
    </div>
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
document.querySelectorAll('[data-hero-preview]').forEach((input) => {
    input.addEventListener('change', function () {
        const file = this.files?.[0];
        const targetId = this.getAttribute('data-hero-preview');
        const preview = targetId ? document.getElementById(targetId) : null;
        if (!file || !preview) return;
        preview.src = URL.createObjectURL(file);
    });
});
</script>
@endpush
