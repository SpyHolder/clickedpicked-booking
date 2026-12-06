@extends('layouts.admin')
@section('title', 'Detail Request ' . $editRequest->kode_request)
@section('content')
@php
    $st = $editRequest->status_edit->value;
    $badgeColor = match ($st) {
        'menunggu_verifikasi' => 'bg-amber-100 text-amber-900 border border-amber-200',
        'pending' => 'bg-slate-100 text-slate-800 border border-slate-200',
        'diproses' => 'bg-sky-100 text-sky-900 border border-sky-200',
        'selesai' => 'bg-teal-100 text-teal-900 border border-teal-200',
        'dikirim' => 'bg-emerald-100 text-emerald-900 border border-emerald-200',
        'ditolak' => 'bg-red-100 text-red-900 border border-red-200',
        default => 'bg-slate-100 text-slate-700',
    };
    $uploadedPhotos = $editRequest->editedPhotos ?? collect();
    $fotoFramePhotos = $uploadedPhotos->where('kategori_hasil', 'foto_frame');
    $customFramePhotos = $uploadedPhotos->where('kategori_hasil', 'custom_frame');
    $readyPhotosCount = $uploadedPhotos->filter(fn ($p) => !empty($p->drive_file_id))->count();
    $localPhotosCount = $uploadedPhotos->filter(fn ($p) => str_starts_with((string) ($p->drive_file_id ?? ''), 'local:'))->count();
    $uploadingPhotosCount = $uploadedPhotos->filter(fn ($p) => empty($p->drive_file_id) && str_starts_with((string) ($p->drive_url ?? ''), 'temp:'))->count();
    $failedPhotosCount = $uploadedPhotos->filter(fn ($p) => empty($p->drive_file_id) && str_starts_with((string) ($p->drive_url ?? ''), 'failed:'))->count();
    $hasUploadingPhotos = $uploadingPhotosCount > 0;
@endphp

<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="font-mono text-2xl font-black text-[#172033]">{{ $editRequest->kode_request }}</h1>
                <span class="status-badge {{ $badgeColor }}">
                    {{ $editRequest->status_edit->label() }}
                </span>
                @if ($editRequest->jenis_layanan === 'custom_frame')
                    <span class="status-badge border border-[#7b2631]/30 bg-[#7b2631]/10 text-[#7b2631]">
                        Custom Frame ({{ $editRequest->jumlah_slot ?? $editRequest->items->count() }} Slot)
                    </span>
                @else
                    <span class="status-badge border border-slate-300 bg-slate-100 text-[#172033]">
                        Foto + Frame {{ $editRequest->frame ? '· ' . $editRequest->frame->kode_frame : '' }}
                    </span>
                @endif
                @if ($editRequest->perlu_dicek)
                    <span class="status-badge border border-amber-300 bg-amber-50 text-amber-800">
                        <i class="fa-solid fa-triangle-exclamation mr-1 text-amber-700"></i> Perlu dicek (belum terhubung booking)
                    </span>
                @endif
            </div>
            <p class="mt-1 text-xs text-slate-500">
                Dibuat {{ $editRequest->created_at?->translatedFormat('d M Y, H:i') }} · Sumber: <strong class="uppercase">{{ $editRequest->sumber->value }}</strong>
            </p>
        </div>

        <a href="{{ route('admin.edit-foto.index') }}" class="rounded-md border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">
            <i class="fa-solid fa-arrow-left mr-1"></i> Kembali ke Antrian
        </a>
    </div>

    {{-- Notifikasi Kirim WhatsApp Manual / Fallback --}}
    @if (session('wa_redirect_url'))
        @php
            $isWaFallback = session()->has('error');
        @endphp
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-lg border p-4 {{ $isWaFallback ? 'border-amber-300 bg-amber-50' : 'border-emerald-300 bg-emerald-50' }}">
            <div>
                <p class="text-sm font-bold {{ $isWaFallback ? 'text-amber-950' : 'text-emerald-950' }}">
                    <i class="fa-solid {{ $isWaFallback ? 'fa-triangle-exclamation text-amber-700' : 'fa-check text-emerald-700' }} mr-1.5"></i>
                    {{ $isWaFallback ? 'Kirim manual via WhatsApp:' : 'Pengiriman tercatat! Klik tombol di samping untuk membuka WhatsApp pelanggan.' }}
                </p>
                <p class="text-xs {{ $isWaFallback ? 'text-amber-800' : 'text-emerald-800' }}">Pesan otomatis sudah terisi dengan nama pelanggan dan tautan hasil edit.</p>
            </div>
            <a href="{{ session('wa_redirect_url') }}" target="_blank" rel="noopener"
                class="rounded-md px-4 py-2.5 text-xs font-bold text-white {{ $isWaFallback ? 'bg-amber-700 hover:bg-amber-800' : 'bg-emerald-700 hover:bg-emerald-800' }}">
                Buka WhatsApp Pelanggan <i class="fa-brands fa-whatsapp ml-1"></i>
            </a>
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-12 items-start">
        {{-- Kolom Kiri (8 cols): Data Pelanggan, Detail Frame & Slot Foto, dan Panel Upload Hasil Edit --}}
        <div class="space-y-6 xl:col-span-8">

            {{-- Card 1: Informasi Pelanggan & Sesi Booking --}}
            <div class="rounded-lg border border-slate-200 bg-white p-5">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Informasi Pelanggan & Studio</h2>

                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <p class="text-xs text-slate-400">Nama Pelanggan</p>
                        <p class="mt-0.5 text-sm font-bold text-[#172033]">{{ $editRequest->nama_pelanggan }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-400">Nomor WhatsApp</p>
                        <p class="mt-0.5 font-mono text-sm font-bold text-[#172033]">{{ $editRequest->nomor_wa }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-400">Studio</p>
                        <p class="mt-0.5 text-sm font-bold text-[#172033]">{{ $editRequest->room?->nama_room ?? '-' }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-400">Booking Terkait</p>
                        @if ($editRequest->booking)
                            <a href="{{ route('admin.booking.show', $editRequest->booking->id_booking) }}"
                                class="mt-0.5 inline-block font-mono text-sm font-bold text-[#163b71] underline">
                                {{ $editRequest->booking->kode_booking }}
                            </a>
                            @if ($editRequest->detail)
                                <p class="text-xs text-slate-500">
                                    Sesi: {{ $editRequest->detail->tanggal_sesi?->format('d M Y') }} ({{ $editRequest->detail->jam_mulai }} - {{ $editRequest->detail->jam_selesai }})
                                </p>
                            @endif
                        @else
                            <p class="mt-0.5 text-xs font-semibold text-amber-700">Tidak terhubung ke booking otomatis</p>
                        @endif
                    </div>
                </div>

                {{-- Form Koreksi Data (Hanya saat menunggu_verifikasi) --}}
                @if ($st === 'menunggu_verifikasi')
                    <details class="mt-5 rounded-md border border-slate-200 bg-slate-50 p-4">
                        <summary class="cursor-pointer text-xs font-bold text-slate-700">
                            <i class="fa-solid fa-pen-to-square mr-1"></i> Koreksi Data Pelanggan / Kaitkan Kode Booking Manual
                        </summary>
                        <form method="POST" action="{{ route('admin.edit-foto.update', $editRequest->id_request) }}" class="mt-4 space-y-3">
                            @csrf
                            @method('PATCH')
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="field-label text-xs">Nama Pelanggan</label>
                                    <input type="text" name="nama_pelanggan" value="{{ old('nama_pelanggan', $editRequest->nama_pelanggan) }}" class="field-input bg-white text-sm" required>
                                </div>
                                <div>
                                    <label class="field-label text-xs">Nomor WhatsApp</label>
                                    <input type="text" name="nomor_wa" value="{{ old('nomor_wa', $editRequest->nomor_wa) }}" class="field-input bg-white text-sm" required>
                                </div>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="field-label text-xs">Kode Booking (opsional)</label>
                                    <input type="text" name="kode_booking" value="{{ old('kode_booking', $editRequest->booking?->kode_booking) }}"
                                        class="field-input bg-white font-mono text-sm uppercase" placeholder="BK-XXXXXXXX">
                                </div>
                                <div class="flex items-end pb-1">
                                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-700">
                                        <input type="checkbox" name="mark_checked" value="1" class="rounded border-slate-300">
                                        Hapus penanda "Perlu dicek"
                                    </label>
                                </div>
                            </div>
                            <div>
                                <label class="field-label text-xs">Catatan</label>
                                <textarea name="catatan" rows="2" class="field-input bg-white text-sm">{{ old('catatan', $editRequest->catatan) }}</textarea>
                            </div>
                            <button type="submit" class="rounded-md bg-[#172033] px-4 py-2 text-xs font-bold text-white hover:bg-slate-800">
                                Simpan Koreksi
                            </button>
                        </form>
                    </details>
                @endif
            </div>

            {{-- Card 2: Detail Pilihan Frame & Kode Foto per Slot (Dari Google Drive) --}}
            <div class="rounded-lg border border-slate-200 bg-white p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Pilihan Frame & Daftar Kode Foto (Google Drive)</h2>
                    </div>
                    <span class="rounded bg-slate-100 px-2.5 py-1 text-xs font-bold text-[#172033]">
                        Total {{ $editRequest->items->count() }} Slot Foto
                    </span>
                </div>

                {{-- Ringkasan & Preview Frame yang Dipilih Pelanggan --}}
                <div class="mt-3 flex flex-wrap items-start gap-4 rounded-md border border-slate-200 bg-[#f8f7f2] p-3.5">
                    @if ($editRequest->jenis_layanan !== 'custom_frame' && $editRequest->frame)
                        @php
                            $selectedFrame = $editRequest->frame;
                            $framePreviewUrl = $selectedFrame->preview_path ? asset('storage/' . $selectedFrame->preview_path) : null;
                        @endphp
                        <div class="shrink-0">
                            @if ($framePreviewUrl)
                                <button type="button"
                                    class="admin-zoom-preview-btn group relative block h-28 w-20 overflow-hidden rounded-md border border-slate-300 bg-white shadow-2xs transition hover:border-[#7b2631] cursor-pointer"
                                    data-preview-src="{{ $framePreviewUrl }}"
                                    data-preview-title="{{ $selectedFrame->kode_frame }} — {{ $selectedFrame->nama_frame }}"
                                    title="Klik untuk memperbesar preview frame">
                                    <img src="{{ $framePreviewUrl }}"
                                        alt="Preview {{ $selectedFrame->nama_frame }}"
                                        class="h-full w-full object-contain p-1 transition duration-200 group-hover:scale-105">
                                    <span class="absolute bottom-1 right-1 rounded bg-[#172033]/80 px-1.5 py-0.5 text-[9px] font-bold text-white">
                                        <i class="fa-solid fa-magnifying-glass-plus" aria-hidden="true"></i>
                                    </span>
                                </button>
                            @else
                                <div class="flex h-28 w-20 flex-col items-center justify-center gap-1 rounded-md border border-slate-300 p-1.5 shadow-2xs"
                                    style="background-color: {{ $selectedFrame->warna_aksen ?: '#172033' }}">
                                    @for ($s = 1; $s <= min((int) $selectedFrame->jumlah_slot, 4); $s++)
                                        <div class="w-full flex-1 rounded-[2px] bg-white/85"></div>
                                    @endfor
                                </div>
                            @endif
                        </div>
                    @endif

                    <div class="min-w-0 flex-1">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Jenis Layanan & Frame</p>
                        @if ($editRequest->jenis_layanan === 'custom_frame')
                            <p class="mt-0.5 text-sm font-black text-[#7b2631]">
                                Custom Frame (Request Desain Khusus · {{ $editRequest->jumlah_slot ?? $editRequest->items->count() }} Slot Foto)
                            </p>
                        @else
                            <p class="mt-0.5 text-sm font-black text-[#172033]">
                                Foto + Frame Katalog:
                                @if ($editRequest->frame)
                                    <span class="font-mono text-[#7b2631]">{{ $editRequest->frame->kode_frame }}</span> — {{ $editRequest->frame->nama_frame }} ({{ $editRequest->frame->jumlah_slot }} Slot)
                                @else
                                    Template Studio ({{ $editRequest->jumlah_slot ?? $editRequest->items->count() }} Slot)
                                @endif
                            </p>
                            @if ($editRequest->frame?->deskripsi)
                                <p class="mt-1 text-xs text-slate-600">{{ $editRequest->frame->deskripsi }}</p>
                            @endif
                            @if (!empty($framePreviewUrl))
                                <div class="mt-2.5 flex flex-wrap items-center gap-2">
                                    <button type="button"
                                        class="admin-zoom-preview-btn inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-bold text-[#172033] hover:bg-slate-100 cursor-pointer"
                                        data-preview-src="{{ $framePreviewUrl }}"
                                        data-preview-title="{{ $editRequest->frame->kode_frame }} — {{ $editRequest->frame->nama_frame }}">
                                        <i class="fa-solid fa-expand text-[10px]" aria-hidden="true"></i>
                                        <span>Perbesar Preview Frame</span>
                                    </button>
                                    <a href="{{ $framePreviewUrl }}" target="_blank" rel="noopener noreferrer"
                                        class="inline-flex items-center gap-1 text-[11px] font-bold text-[#7b2631] hover:underline">
                                        <span>Buka di Tab Baru</span>
                                        <i class="fa-solid fa-arrow-up-right-from-square text-[10px]" aria-hidden="true"></i>
                                    </a>
                                </div>
                            @endif
                        @endif
                    </div>
                </div>

                {{-- Daftar Kode Foto per Slot --}}
                <div class="mt-4 divide-y divide-slate-200 rounded-md border border-slate-200">
                    @foreach ($editRequest->items as $idx => $item)
                        @php
                            $hasRawSource = !empty($item->drive_file_id) && !empty($editRequest->booking?->raw_drive_folder_id);
                        @endphp
                        <div class="flex flex-wrap items-center justify-between gap-3 p-3.5">
                            <div class="flex items-center gap-3 min-w-0">
                                @if ($hasRawSource)
                                    <button type="button"
                                        class="admin-zoom-preview-btn group relative h-14 w-14 shrink-0 overflow-hidden rounded border border-slate-200 bg-slate-100 hover:border-[#7b2631] cursor-pointer"
                                        data-preview-src="{{ route('admin.edit-foto.item.raw-thumb', [$editRequest->id_request, $item->id_item]) }}"
                                        data-preview-title="Slot #{{ $idx + 1 }} — {{ $item->nama_file }}"
                                        title="Klik untuk memperbesar foto">
                                        <img src="{{ route('admin.edit-foto.item.raw-thumb', [$editRequest->id_request, $item->id_item]) }}"
                                            alt="{{ $item->nama_file }}"
                                            class="h-full w-full object-cover transition group-hover:scale-105" loading="lazy">
                                    </button>
                                @endif
                                <span class="inline-flex h-6 w-16 shrink-0 items-center justify-center rounded bg-[#172033] text-[11px] font-bold text-white">
                                    Slot #{{ $idx + 1 }}
                                </span>
                                <div class="min-w-0">
                                    <span class="block truncate font-mono text-sm font-black text-[#172033]">{{ $item->nama_file }}</span>
                                    @if ($item->instruksi_edit)
                                        <p class="text-xs text-slate-600">Instruksi: {{ $item->instruksi_edit }}</p>
                                    @endif
                                </div>
                            </div>

                            @if ($hasRawSource)
                                <a href="{{ route('admin.edit-foto.item.download', [$editRequest->id_request, $item->id_item]) }}"
                                    class="shrink-0 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-[#172033] hover:bg-slate-50">
                                    <i class="fa-solid fa-download mr-1 text-[11px]" aria-hidden="true"></i> Unduh Asli
                                </a>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if ($editRequest->catatan)
                    <div class="mt-4 rounded-md border border-amber-200 bg-amber-50/70 p-3.5">
                        <p class="text-xs font-bold uppercase tracking-wider text-amber-900">Catatan Pelanggan / Konsep Custom Frame</p>
                        <p class="mt-1 text-sm text-slate-800">{{ $editRequest->catatan }}</p>
                    </div>
                @endif
            </div>

            {{-- Card 3: PANEL UPLOAD HASIL EDIT (Foto + Frame & Custom Frame) --}}
            <div class="rounded-lg border border-slate-200 bg-white p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-[#7b2631]">Upload Hasil Edit (Foto + Frame / Custom Frame)</h2>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($driveConfigured ?? false)
                            <span class="status-badge border border-emerald-200 bg-emerald-50 text-emerald-700">
                                <i class="fa-brands fa-google-drive mr-1" aria-hidden="true"></i> Drive Aktif
                            </span>
                        @endif
                        <span class="status-badge border border-slate-200 bg-slate-100 text-[#172033]">
                            {{ $uploadedPhotos->count() }} File Terunggah
                        </span>
                    </div>
                </div>

                @if (!($driveConfigured ?? false))
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-950">
                        <div class="min-w-0 flex-1">
                            <p class="font-bold">
                                <i class="fa-solid fa-triangle-exclamation mr-1.5 text-amber-700" aria-hidden="true"></i>
                                Google Drive Belum Dihubungkan (OAuth 2.0)
                            </p>
                            <p class="mt-0.5 text-[11px] text-amber-900">
                                File yang diunggah saat ini tersimpan di penyimpanan lokal server.
                            </p>
                        </div>
                        <a href="{{ route('admin.settings.edit') }}#google-drive-integration"
                            class="shrink-0 rounded-md bg-[#7b2631] px-3.5 py-2 text-xs font-bold text-white transition hover:bg-[#9c2e3c]">
                            <i class="fa-brands fa-google-drive mr-1.5" aria-hidden="true"></i> Hubungkan Google Drive
                        </a>
                    </div>
                @elseif ($localPhotosCount > 0)
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-sky-200 bg-sky-50 px-4 py-3 text-xs text-sky-950">
                        <div class="min-w-0 flex-1">
                            <p class="font-bold">
                                <i class="fa-brands fa-google-drive mr-1.5 text-sky-700" aria-hidden="true"></i>
                                {{ $localPhotosCount }} Foto Masih Tersimpan Lokal di Server
                            </p>
                            <p class="mt-0.5 text-[11px] text-sky-900">
                                Google Drive kini sudah terhubung. Pindahkan foto lokal di request ini ke folder Google Drive pelanggan agar tautan WhatsApp langsung mengarah ke Drive.
                            </p>
                        </div>
                        <form method="POST" action="{{ route('admin.edit-foto.sync-drive', $editRequest->id_request) }}">
                            @csrf
                            <button type="submit"
                                class="shrink-0 rounded-md bg-[#172033] px-3.5 py-2 text-xs font-bold text-white transition hover:bg-[#7b2631] cursor-pointer">
                                <i class="fa-solid fa-cloud-arrow-up mr-1.5" aria-hidden="true"></i> Kirim {{ $localPhotosCount }} Foto ke Google Drive
                            </button>
                        </form>
                    </div>
                @endif

                @if (!empty($editRequest->drive_folder_url))
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-emerald-200 bg-emerald-50/70 px-4 py-3 text-xs">
                        <div class="min-w-0 flex-1">
                            <p class="font-bold text-emerald-950">
                                <i class="fa-brands fa-google-drive mr-1.5 text-emerald-700" aria-hidden="true"></i>
                                {{ str_starts_with((string) $editRequest->drive_folder_id, 'local-folder:') ? 'Tautan Galeri Pelanggan' : 'Folder Google Drive Pelanggan Tersedia' }}
                            </p>
                            <p class="mt-0.5 truncate font-mono text-[11px] text-emerald-800" id="drive-folder-url-text">{{ $editRequest->drive_folder_url }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" id="copy-drive-folder-btn"
                                class="rounded border border-emerald-300 bg-white px-2.5 py-1.5 text-[11px] font-bold text-emerald-900 hover:bg-emerald-100 cursor-pointer">
                                <i class="fa-regular fa-copy mr-1" aria-hidden="true"></i>
                                <span id="copy-drive-folder-label">Salin Link</span>
                            </button>
                            <a href="{{ $editRequest->drive_folder_url }}" target="_blank" rel="noopener noreferrer"
                                class="rounded bg-emerald-700 px-3 py-1.5 text-[11px] font-bold text-white hover:bg-emerald-800">
                                Buka Folder <i class="fa-solid fa-arrow-up-right-from-square ml-1 text-[10px]" aria-hidden="true"></i>
                            </a>
                        </div>
                    </div>
                @endif

                @if ($hasUploadingPhotos)
                    <div id="drive-uploading-banner" class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-sky-200 bg-sky-50 px-4 py-3 text-xs text-sky-900">
                        <div class="flex items-center gap-2.5">
                            <i class="fa-solid fa-spinner fa-spin text-sky-700" aria-hidden="true"></i>
                            <div>
                                <p class="font-bold">
                                    <span id="drive-uploading-count">{{ $uploadingPhotosCount }}</span> foto sedang diunggah ke Google Drive...
                                </p>
                                <p id="drive-poll-timeout-hint" class="hidden text-[11px] text-amber-800">
                                    Unggahan memakan waktu lebih lama dari biasanya. Klik muat ulang untuk melanjutkan pengecekan status.
                                </p>
                            </div>
                        </div>
                        <button type="button" id="drive-poll-reload-btn" onclick="window.location.reload()"
                            class="hidden rounded border border-amber-300 bg-white px-2.5 py-1 text-[11px] font-bold text-amber-900 hover:bg-amber-100 cursor-pointer">
                            <i class="fa-solid fa-rotate-right mr-1" aria-hidden="true"></i> Muat Ulang
                        </button>
                    </div>
                @endif

                @if (in_array($st, ['diproses', 'selesai', 'dikirim'], true))
                    {{-- Form Upload File Hasil Edit --}}
                    <form method="POST" action="{{ route('admin.edit-foto.upload', $editRequest->id_request) }}"
                        enctype="multipart/form-data"
                        class="mt-4 space-y-4 rounded-md border border-slate-200 bg-[#f8f7f2] p-4">
                        @csrf

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="field-label text-xs">Kategori Hasil yang Diupload *</label>
                                <select name="kategori_hasil" class="field-input bg-white text-xs font-bold" required>
                                    <option value="foto_frame" @selected($editRequest->jenis_layanan !== 'custom_frame')>
                                        Hasil Foto + Frame (Gabungan Foto & Frame)
                                    </option>
                                    <option value="custom_frame" @selected($editRequest->jenis_layanan === 'custom_frame')>
                                        Hasil Custom Frame (Desain Frame Khusus + Foto)
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label class="field-label text-xs">Kaitkan ke Slot Tertentu (Opsional)</label>
                                <select name="id_item" class="field-input bg-white text-xs">
                                    <option value="">— Hasil Gabungan Semua Slot Frame —</option>
                                    @foreach ($editRequest->items as $idx => $item)
                                        <option value="{{ $item->id_item }}">
                                            Slot #{{ $idx + 1 }} ({{ $item->nama_file }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="field-label text-xs">Pilih File Gambar Hasil Edit (JPG, PNG, WEBP — Bisa pilih beberapa file sekaligus) *</label>
                            <input type="file" name="photos[]" multiple accept=".jpg,.jpeg,.png,.webp"
                                class="field-input bg-white text-xs" required>
                            @error('photos')
                                <p class="field-error">{{ $message }}</p>
                            @enderror
                            @error('photos.*')
                                <p class="field-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <button type="submit" class="rounded-md bg-[#172033] px-4 py-2.5 text-xs font-bold text-white hover:bg-[#7b2631]">
                            <i class="fa-solid fa-upload mr-1"></i> Upload File Hasil Edit Sekarang
                        </button>
                    </form>

                    {{-- Opsional: Simpan Link Folder Google Drive Eksternal --}}
                    <form method="POST" action="{{ route('admin.edit-foto.drive-link', $editRequest->id_request) }}"
                        class="mt-3 flex flex-wrap items-end gap-2 rounded-md border border-slate-200 bg-slate-50 p-3">
                        @csrf
                        <div class="w-full sm:w-auto sm:flex-1 min-w-0">
                            <label class="field-label text-xs">Link Folder Google Drive Hasil Edit (Opsional)</label>
                            <input type="url" name="drive_folder_url" value="{{ old('drive_folder_url', $editRequest->drive_folder_url) }}"
                                class="field-input bg-white text-xs" placeholder="https://drive.google.com/drive/folders/...">
                        </div>
                        <button type="submit" class="h-10 rounded-md border border-slate-300 bg-white px-3.5 text-xs font-bold text-[#172033] hover:bg-slate-100 cursor-pointer">
                            Simpan Link
                        </button>
                    </form>
                @else
                    <div class="mt-4 rounded-md border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs font-medium text-amber-900">
                        Panel upload aktif saat permintaan berstatus <strong>Diproses</strong>.
                    </div>
                @endif

                {{-- Daftar File Hasil Edit yang Sudah Diupload --}}
                @if ($uploadedPhotos->isNotEmpty())
                    <div class="mt-5 space-y-4">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Galeri Hasil Edit</h3>
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach ($uploadedPhotos as $photo)
                                @php
                                    $pFileId = (string) ($photo->drive_file_id ?? '');
                                    $pUrl = (string) ($photo->drive_url ?? '');
                                    $pState = match (true) {
                                        $pFileId !== '' && !str_starts_with($pFileId, 'local:') => 'drive',
                                        str_starts_with($pFileId, 'local:') => 'local',
                                        str_starts_with($pUrl, 'failed:') => 'failed',
                                        str_starts_with($pUrl, 'temp:') => 'uploading',
                                        default => 'unknown',
                                    };
                                @endphp
                                <div class="flex flex-col justify-between rounded-md border {{ $pState === 'failed' ? 'border-red-200 bg-red-50/30' : 'border-slate-200 bg-white' }} p-3">
                                    <div>
                                        {{-- Status Header di Luar Gambar (Tidak menutupi foto hasil edit) --}}
                                        <div class="mb-2 flex items-center justify-between gap-2">
                                            <span class="rounded px-2 py-0.5 text-[10px] font-bold {{ $photo->kategori_hasil === 'custom_frame' ? 'bg-[#7b2631] text-white' : 'bg-[#172033] text-white' }}">
                                                {{ $photo->kategori_hasil === 'custom_frame' ? 'Custom Frame' : 'Foto + Frame' }}
                                            </span>

                                            @if ($pState === 'drive')
                                                <span class="rounded bg-emerald-700 px-2 py-0.5 text-[10px] font-bold text-white">
                                                    <i class="fa-brands fa-google-drive mr-0.5" aria-hidden="true"></i> Drive
                                                </span>
                                            @elseif ($pState === 'local')
                                                <span class="rounded bg-slate-700 px-2 py-0.5 text-[10px] font-bold text-white">
                                                    <i class="fa-solid fa-hard-drive mr-0.5" aria-hidden="true"></i> Lokal
                                                </span>
                                            @elseif ($pState === 'uploading')
                                                <span class="rounded bg-sky-700 px-2 py-0.5 text-[10px] font-bold text-white">
                                                    Antrean
                                                </span>
                                            @elseif ($pState === 'failed')
                                                <span class="rounded bg-red-700 px-2 py-0.5 text-[10px] font-bold text-white">
                                                    Gagal
                                                </span>
                                            @endif
                                        </div>

                                        <div class="{{ in_array($pState, ['drive', 'local'], true) ? 'img-skeleton ' : '' }}relative aspect-4/3 w-full overflow-hidden rounded border border-slate-100 bg-slate-100">
                                            @if ($pState === 'drive')
                                                <img src="https://drive.google.com/thumbnail?id={{ $pFileId }}&sz=w600" alt="{{ $photo->nama_file }}"
                                                    class="h-full w-full object-contain"
                                                    onerror="this.classList.add('hidden'); this.nextElementSibling?.classList.remove('hidden');">
                                                <div class="hidden flex h-full w-full flex-col items-center justify-center gap-1.5 bg-emerald-50/70 text-emerald-800">
                                                    <i class="fa-brands fa-google-drive text-2xl" aria-hidden="true"></i>
                                                    <span class="text-[11px] font-bold">Tersimpan di Google Drive</span>
                                                </div>
                                            @elseif ($pState === 'local')
                                                <img src="{{ $photo->drive_url }}" alt="{{ $photo->nama_file }}"
                                                    class="h-full w-full object-contain">
                                            @elseif ($pState === 'uploading')
                                                <div class="flex h-full w-full flex-col items-center justify-center gap-2 bg-sky-50/70 text-sky-800">
                                                    <i class="fa-solid fa-spinner fa-spin text-2xl" aria-hidden="true"></i>
                                                    <span class="text-[11px] font-bold">Mengunggah ke Google Drive...</span>
                                                </div>
                                            @elseif ($pState === 'failed')
                                                <div class="flex h-full w-full flex-col items-center justify-center gap-2 bg-red-50 text-red-700">
                                                    <i class="fa-solid fa-triangle-exclamation text-2xl" aria-hidden="true"></i>
                                                    <span class="text-[11px] font-bold">Gagal Mengunggah</span>
                                                </div>
                                            @endif
                                        </div>
                                        <p class="mt-2 truncate font-mono text-xs font-bold text-[#172033]" title="{{ $photo->nama_file }}">
                                            {{ $photo->nama_file }}
                                        </p>
                                        <p class="text-[11px] text-slate-500">
                                            {{ number_format(($photo->ukuran_file ?? 0) / 1024, 0) }} KB
                                            @if ($photo->item)
                                                · Slot: {{ $photo->item->nama_file }}
                                            @endif
                                        </p>
                                    </div>
                                    <div class="mt-3 flex items-center justify-between gap-2 border-t border-slate-100 pt-2">
                                        @if (in_array($pState, ['drive', 'local'], true))
                                            <a href="{{ $photo->drive_url }}" target="_blank" rel="noopener noreferrer"
                                                class="text-xs font-bold text-[#163b71] hover:underline">
                                                Lihat / Unduh <i class="fa-solid fa-arrow-up-right-from-square ml-0.5 text-[10px]" aria-hidden="true"></i>
                                            </a>
                                        @elseif ($pState === 'failed' && in_array($st, ['diproses', 'selesai', 'dikirim'], true))
                                            <form method="POST" action="{{ route('admin.edit-foto.photo.retry', [$editRequest->id_request, $photo->id_photo]) }}">
                                                @csrf
                                                <button type="submit" class="text-xs font-bold text-[#7b2631] hover:underline cursor-pointer">
                                                    <i class="fa-solid fa-rotate-right mr-1" aria-hidden="true"></i> Coba Lagi
                                                </button>
                                            </form>
                                        @elseif ($pState === 'uploading')
                                            <span class="text-[11px] font-semibold text-sky-700">Memproses ke Drive...</span>
                                        @else
                                            <span class="text-[11px] text-slate-400">—</span>
                                        @endif

                                        @if (in_array($st, ['diproses', 'selesai', 'dikirim'], true))
                                            <form method="POST" action="{{ route('admin.edit-foto.photo.destroy', [$editRequest->id_request, $photo->id_photo]) }}"
                                                onsubmit="return confirm('Hapus file hasil edit ini?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-xs font-bold text-red-600 hover:underline cursor-pointer">
                                                    Hapus
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

        {{-- Kolom Kanan (4 cols): Panel Tindakan Status & Kirim WhatsApp --}}
        <div class="space-y-6 xl:col-span-4">
            <div class="rounded-lg border border-slate-200 bg-white p-5">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Tindakan Operasional</h2>

                <div class="mt-4 space-y-3">
                    @if ($st === 'menunggu_verifikasi')
                        <form method="POST" action="{{ route('admin.edit-foto.accept', $editRequest->id_request) }}">
                            @csrf
                            <button type="submit" class="w-full rounded-md bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white transition hover:bg-emerald-800 cursor-pointer">
                                <i class="fa-solid fa-check mr-1"></i> Terima &amp; Masukkan Antrian
                            </button>
                        </form>
                    @endif

                    @if ($st === 'pending')
                        <form method="POST" action="{{ route('admin.edit-foto.claim', $editRequest->id_request) }}">
                            @csrf
                            <button type="submit" class="w-full rounded-md bg-[#172033] px-4 py-2.5 text-xs font-bold text-white transition hover:bg-slate-800 cursor-pointer">
                                Ambil &amp; Mulai Kerjakan
                            </button>
                        </form>
                    @endif

                    @if (in_array($st, ['menunggu_verifikasi', 'pending'], true))
                        <details class="rounded-md border border-red-200 bg-red-50/50 p-3">
                            <summary class="cursor-pointer text-xs font-bold text-red-700">
                                <i class="fa-solid fa-xmark mr-1"></i> Tolak Request Ini
                            </summary>
                            <form method="POST" action="{{ route('admin.edit-foto.reject', $editRequest->id_request) }}" class="mt-3 space-y-2">
                                @csrf
                                <label class="block text-xs font-semibold text-red-900">Alasan Penolakan *</label>
                                <textarea name="alasan_penolakan" rows="2" maxlength="500" required
                                    class="field-input bg-white text-xs" placeholder="Contoh: Nomor file foto tidak ditemukan di folder Drive sesi"></textarea>
                                <button type="submit" class="w-full rounded-md bg-red-600 px-3 py-2 text-xs font-bold text-white hover:bg-red-700 cursor-pointer">
                                    Konfirmasi Tolak
                                </button>
                            </form>
                        </details>
                    @endif

                    @if ($st === 'diproses')
                        <div class="flex items-center justify-between gap-2 rounded-md border border-sky-200 bg-sky-50 px-3.5 py-2.5 text-xs text-sky-900">
                            <span class="font-bold">Dikerjakan: {{ $editRequest->handler?->nama ?? 'Admin' }}</span>
                            <span class="font-mono font-bold text-sky-800">{{ $uploadedPhotos->count() }} file</span>
                        </div>
                        <form method="POST" action="{{ route('admin.edit-foto.complete', $editRequest->id_request) }}">
                            @csrf
                            <button type="submit"
                                @disabled($readyPhotosCount < 1 && empty($editRequest->drive_folder_url))
                                class="w-full rounded-md bg-teal-700 px-4 py-2.5 text-xs font-bold text-white transition hover:bg-teal-800 disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer">
                                <i class="fa-solid fa-check mr-1"></i> Tandai Selesai Edit
                            </button>
                        </form>
                    @endif

                    @if (in_array($st, ['selesai', 'dikirim'], true))
                        {{-- Form Kirim Hasil ke WhatsApp Pelanggan --}}
                        <form method="POST" action="{{ route('admin.edit-foto.send-wa', $editRequest->id_request) }}"
                            class="space-y-3 rounded-md border border-teal-200 bg-teal-50/60 p-3.5">
                            @csrf
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-xs font-bold text-teal-950">Kirim Hasil Edit ke WhatsApp Pelanggan</p>
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ ($wahaConfigured ?? false) ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                                    {{ ($wahaConfigured ?? false) ? 'Otomatis WAHA' : 'Manual wa.me' }}
                                </span>
                            </div>
                            <div>
                                <label class="field-label text-xs">Pesan WhatsApp *</label>
                                <textarea name="pesan" rows="4" class="field-input bg-white text-xs" required>{{ old('pesan', $defaultWaMessage) }}</textarea>
                            </div>
                            <button type="submit" class="w-full rounded-md bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white transition hover:bg-emerald-800 cursor-pointer">
                                {{ $st === 'dikirim' ? 'Kirim Ulang ke WhatsApp' : 'Kirim Hasil via WhatsApp' }}
                            </button>
                            @if ($editRequest->deliveries->isNotEmpty())
                                @php $lastDelivery = $editRequest->deliveries->first(); @endphp
                                <p class="text-[11px] text-teal-900/80">
                                    Riwayat terakhir: <strong>{{ $lastDelivery->status_pengiriman?->label() }}</strong>
                                    ({{ strtoupper($lastDelivery->metode) }})
                                    @if ($lastDelivery->error_message)
                                        — <span class="text-red-700">{{ $lastDelivery->error_message }}</span>
                                    @endif
                                </p>
                            @endif
                        </form>
                    @endif

                    @if ($st === 'dikirim')
                        <form method="POST" action="{{ route('admin.edit-foto.reopen', $editRequest->id_request) }}">
                            @csrf
                            <button type="submit" class="w-full rounded-md border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">
                                <i class="fa-solid fa-rotate-left mr-1"></i> Buka Kembali untuk Revisi
                            </button>
                        </form>
                    @endif

                    @if ($st === 'ditolak')
                        <div class="rounded-md border border-red-200 bg-red-50 p-3.5 text-xs text-red-900">
                            <p class="font-bold">Alasan Penolakan:</p>
                            <p class="mt-1">{{ $editRequest->alasan_penolakan }}</p>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Log Riwayat Status --}}
            <div class="rounded-lg border border-slate-200 bg-white p-5">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Riwayat Perubahan Status</h2>
                <div class="mt-4 space-y-3">
                    @forelse ($editRequest->statusLogs as $log)
                        <div class="border-l-2 border-slate-200 pl-3 text-xs">
                            <p class="font-bold text-slate-800">
                                @if ($log->status_lama)
                                    {{ $log->status_lama }} <i class="fa-solid fa-arrow-right text-[10px] text-slate-400"></i>
                                @endif
                                {{ $log->status_baru }}
                            </p>
                            <p class="text-slate-500">
                                {{ $log->changed_at?->translatedFormat('d M Y, H:i') }}
                                @if ($log->admin)
                                    · oleh {{ $log->admin->nama }}
                                @endif
                            </p>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400">Belum ada log status.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- Modal Zoom Preview Frame & Foto Slot --}}
    <div id="admin-preview-modal" class="modal-backdrop fixed inset-0 z-50 hidden items-center justify-center bg-[#172033]/80 p-4 backdrop-blur-xs">
        <div class="modal-dialog relative w-full max-w-2xl overflow-hidden rounded-lg border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3.5">
                <h3 id="admin-preview-modal-title" class="text-sm font-black text-[#172033]">Preview</h3>
                <button type="button" id="admin-preview-modal-close"
                    class="flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 bg-slate-50 text-slate-600 transition hover:bg-slate-100 cursor-pointer"
                    aria-label="Tutup preview">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <div class="flex max-h-[75vh] items-center justify-center bg-slate-100 p-4">
                <img id="admin-preview-modal-img" src="" alt="Preview" class="max-h-[68vh] w-auto rounded object-contain">
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const modal = document.getElementById('admin-preview-modal');
    const modalImg = document.getElementById('admin-preview-modal-img');
    const modalTitle = document.getElementById('admin-preview-modal-title');
    const closeBtn = document.getElementById('admin-preview-modal-close');

    function closePreviewModal() {
        if (!modal) return;
        modal.classList.remove('is-open');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 180);
    }

    document.querySelectorAll('.admin-zoom-preview-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const src = this.getAttribute('data-preview-src');
            const title = this.getAttribute('data-preview-title') || 'Preview';
            if (!modal || !modalImg || !src) return;
            modalImg.src = src;
            if (modalTitle) modalTitle.textContent = title;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            requestAnimationFrame(() => modal.classList.add('is-open'));
        });
    });

    closeBtn?.addEventListener('click', closePreviewModal);
    modal?.addEventListener('click', function (e) {
        if (e.target === modal) closePreviewModal();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) {
            closePreviewModal();
        }
    });
})();

document.getElementById('copy-drive-folder-btn')?.addEventListener('click', function () {
    const urlText = document.getElementById('drive-folder-url-text')?.textContent?.trim();
    const label = document.getElementById('copy-drive-folder-label');
    if (!urlText || !navigator.clipboard) return;

    navigator.clipboard.writeText(urlText).then(() => {
        if (!label) return;
        label.textContent = 'Tersalin';
        setTimeout(() => { label.textContent = 'Salin Link'; }, 1800);
    });
});

@if ($hasUploadingPhotos)
(function () {
    const statusUrl = @json(route('admin.edit-foto.status', $editRequest->id_request));
    const countEl = document.getElementById('drive-uploading-count');
    let attempts = 0;
    const maxAttempts = 60;

    const timer = setInterval(async () => {
        attempts++;
        try {
            const res = await fetch(statusUrl, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });
            if (!res.ok) return;
            const data = await res.json();
            if (countEl && Array.isArray(data.photos)) {
                const remaining = data.photos.filter(p => p.state === 'uploading').length;
                if (remaining > 0) countEl.textContent = String(remaining);
            }
            if (!data.has_pending) {
                clearInterval(timer);
                window.location.reload();
                return;
            }
        } catch (err) {
            // Abaikan error jaringan sementara saat polling
        }

        if (attempts >= maxAttempts) {
            clearInterval(timer);
            document.getElementById('drive-poll-timeout-hint')?.classList.remove('hidden');
            document.getElementById('drive-poll-reload-btn')?.classList.remove('hidden');
        }
    }, 2500);
})();
@endif
</script>
@endpush
