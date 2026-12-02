@extends('layouts.admin')
@section('title', 'Kelola Cabang')
@section('content')
@php
    $branchesPayload = $branches->mapWithKeys(fn ($b) => [
        $b->id_branch => [
            'id' => $b->id_branch,
            'kode_cabang' => $b->kode_cabang,
            'nama_cabang' => $b->nama_cabang,
            'nama_studio' => $b->nama_studio,
            'alamat' => $b->alamat,
            'kota' => $b->kota,
            'deskripsi' => $b->deskripsi,
            'no_whatsapp' => $b->no_whatsapp,
            'google_maps_url' => $b->google_maps_url,
            'google_maps_embed_url' => $b->google_maps_embed_url,
            'jam_buka_weekday' => substr((string) $b->jam_buka_weekday, 0, 5),
            'jam_tutup_weekday' => substr((string) $b->jam_tutup_weekday, 0, 5),
            'jam_buka_weekend' => substr((string) $b->jam_buka_weekend, 0, 5),
            'jam_tutup_weekend' => substr((string) $b->jam_tutup_weekend, 0, 5),
            'jam_slot_mulai' => substr((string) $b->jam_slot_mulai, 0, 5),
            'jam_slot_selesai' => substr((string) $b->jam_slot_selesai, 0, 5),
            'bisa_booking' => (bool) $b->bisa_booking,
            'urutan' => (int) ($b->urutan ?? 1),
            'update_url' => route('admin.branches.update', $b->id_branch),
        ],
    ]);
    $reopenMode = $errors->any() ? old('_modal_mode', '') : '';
    $reopenId = $errors->any() ? old('_modal_id', '') : '';
@endphp

<div class="space-y-5">
    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black tracking-tight text-[#172033]">Kelola Cabang</h1>
            <p class="mt-0.5 text-xs text-slate-500">Lokasi, jam operasional, dan tautan Google Maps setiap cabang.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.studio.index') }}"
                class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 text-xs font-bold text-[#172033] transition hover:bg-slate-50">
                <i class="fa-solid fa-store text-slate-400" aria-hidden="true"></i>
                <span>Kelola Studio</span>
            </a>
            <button type="button" id="btn-open-create-branch"
                class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#172033] px-4 text-xs font-bold text-white transition hover:bg-[#7b2631] cursor-pointer">
                <i class="fa-solid fa-plus text-[11px]" aria-hidden="true"></i>
                <span>Tambah Cabang</span>
            </button>
        </div>
    </div>

    {{-- Mobile Card List --}}
    <div class="space-y-3 md:hidden">
        @forelse ($branches as $branch)
            <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-3">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-bold text-[#172033]">Cabang {{ $branch->nama_cabang }}</p>
                        <p class="text-xs text-slate-500">{{ $branch->nama_studio }}</p>
                    </div>
                    <span class="status-badge {{ $branch->is_active ? 'border border-emerald-200 bg-emerald-50 text-emerald-800' : 'border border-slate-200 bg-slate-100 text-slate-600' }}">
                        {{ $branch->is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </div>

                <div class="space-y-1 text-xs text-slate-600">
                    <p>{{ $branch->alamat }}{{ $branch->kota ? ', ' . $branch->kota : '' }}</p>
                    <p class="text-[11px] text-slate-500 tabular-nums">
                        {{ $branch->compactHoursSummary() }} · Slot {{ $branch->jam_slot_mulai }}–{{ $branch->jam_slot_selesai }}
                    </p>
                    <p class="text-[11px] text-slate-500">
                        {{ $branch->bisa_booking ? 'Booking Online' : 'Khusus Walk-In' }} · {{ $branch->rooms_count }} ruangan
                    </p>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2.5">
                    <a href="{{ $branch->resolvedMapsUrl() }}" target="_blank" rel="noopener noreferrer"
                        class="text-xs font-semibold text-[#7b2631] hover:underline">
                        Google Maps <i class="fa-solid fa-arrow-up-right-from-square ml-0.5 text-[10px]" aria-hidden="true"></i>
                    </a>
                    <div class="flex items-center gap-1.5">
                        <button type="button" data-edit-branch="{{ $branch->id_branch }}"
                            class="btn-edit-branch rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-[#172033] hover:bg-slate-50 cursor-pointer">
                            Edit
                        </button>
                        <form method="POST" action="{{ route('admin.branches.toggle', $branch->id_branch) }}">
                            @csrf
                            <button type="submit"
                                class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer">
                                {{ $branch->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-10 text-center text-sm text-slate-500">
                Belum ada data cabang.
            </div>
        @endforelse
    </div>

    {{-- Desktop Table --}}
    <div class="hidden md:block overflow-hidden rounded-xl border border-slate-200 bg-white">
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b border-slate-200 bg-slate-50/70 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="px-4 py-3">Cabang</th>
                        <th class="px-4 py-3">Lokasi &amp; Peta</th>
                        <th class="px-4 py-3">Jam Operasional</th>
                        <th class="px-4 py-3">Layanan</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse ($branches as $branch)
                        <tr class="transition hover:bg-slate-50/60">
                            <td class="px-4 py-3.5 align-middle">
                                <p class="font-bold text-[#172033]">{{ $branch->nama_cabang }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">{{ $branch->nama_studio }}</p>
                            </td>
                            <td class="px-4 py-3.5 align-middle max-w-xs">
                                <p class="text-xs text-[#172033]">{{ $branch->alamat }}{{ $branch->kota ? ', ' . $branch->kota : '' }}</p>
                                <a href="{{ $branch->resolvedMapsUrl() }}" target="_blank" rel="noopener noreferrer"
                                    class="mt-1 inline-flex items-center gap-1 text-[11px] font-semibold text-[#7b2631] hover:underline">
                                    <span>Google Maps</span>
                                    <i class="fa-solid fa-arrow-up-right-from-square text-[9px]" aria-hidden="true"></i>
                                </a>
                            </td>
                            <td class="px-4 py-3.5 align-middle text-xs text-slate-600 tabular-nums">
                                <p>{{ $branch->compactHoursSummary() }}</p>
                                <p class="mt-0.5 text-[11px] text-slate-400">Slot {{ $branch->jam_slot_mulai }}–{{ $branch->jam_slot_selesai }} WIB</p>
                            </td>
                            <td class="px-4 py-3.5 align-middle text-xs text-slate-600">
                                <p class="font-semibold text-[#172033]">{{ $branch->bisa_booking ? 'Booking Online' : 'Walk-In' }}</p>
                                <p class="mt-0.5 text-[11px] text-slate-400">{{ $branch->rooms_count }} ruangan</p>
                            </td>
                            <td class="px-4 py-3.5 align-middle">
                                <span class="status-badge {{ $branch->is_active ? 'border border-emerald-200 bg-emerald-50 text-emerald-800' : 'border border-slate-200 bg-slate-100 text-slate-600' }}">
                                    {{ $branch->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 align-middle text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button" data-edit-branch="{{ $branch->id_branch }}"
                                        class="btn-edit-branch rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-[#172033] transition hover:bg-slate-50 cursor-pointer">
                                        Edit
                                    </button>
                                    <form method="POST" action="{{ route('admin.branches.toggle', $branch->id_branch) }}">
                                        @csrf
                                        <button type="submit"
                                            class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 cursor-pointer">
                                            {{ $branch->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-sm text-slate-500">
                                Belum ada data cabang. Klik <strong>Tambah Cabang</strong> untuk menambahkan lokasi baru.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Modal Tambah / Edit Cabang --}}
<div id="branch-modal"
    class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/45 p-4 backdrop-blur-[2px]"
    role="dialog" aria-modal="true" aria-labelledby="branch-modal-title">
    <div id="branch-modal-panel"
        class="relative flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <h2 id="branch-modal-title" class="text-base font-black text-[#172033]">Tambah Cabang</h2>
            <button type="button" id="btn-close-branch-modal" aria-label="Tutup modal"
                class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 cursor-pointer">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>

        <form id="branch-modal-form" method="POST" action="{{ route('admin.branches.store') }}" class="overflow-y-auto px-5 py-4 space-y-4">
            @csrf
            <input type="hidden" name="_method" id="branch-form-method" value="POST">
            <input type="hidden" name="_modal_mode" id="branch-modal-mode" value="{{ old('_modal_mode', 'create') }}">
            <input type="hidden" name="_modal_id" id="branch-modal-id" value="{{ old('_modal_id', '') }}">

            @if ($errors->any())
                <div class="rounded-lg border border-red-200 bg-red-50 px-3.5 py-2.5 text-xs text-red-800">
                    <ul class="list-disc pl-4 space-y-0.5">
                        @foreach ($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="grid gap-3 sm:grid-cols-3">
                <div>
                    <label for="bf_nama_cabang" class="mb-1 block text-xs font-semibold text-[#172033]">Nama Cabang *</label>
                    <input id="bf_nama_cabang" type="text" name="nama_cabang" value="{{ old('nama_cabang') }}"
                        placeholder="Contoh: Bintan Center" required maxlength="100"
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm font-medium text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
                <div>
                    <label for="bf_nama_studio" class="mb-1 block text-xs font-semibold text-[#172033]">Nama Studio Tampil *</label>
                    <input id="bf_nama_studio" type="text" name="nama_studio" value="{{ old('nama_studio', 'Clicked Picked Studios') }}"
                        required maxlength="120"
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
                <div id="bf_kode_wrap">
                    <label for="bf_kode_cabang" class="mb-1 block text-xs font-semibold text-[#172033]">Kode <span class="font-normal text-slate-400">(opsional)</span></label>
                    <input id="bf_kode_cabang" type="text" name="kode_cabang" value="{{ old('kode_cabang') }}"
                        placeholder="otomatis dari nama" maxlength="50"
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 font-mono text-xs lowercase text-[#172033] focus:border-[#7b2631] focus:outline-none disabled:bg-slate-50 disabled:text-slate-500">
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <label for="bf_alamat" class="mb-1 block text-xs font-semibold text-[#172033]">Alamat Lengkap *</label>
                    <input id="bf_alamat" type="text" name="alamat" value="{{ old('alamat') }}"
                        placeholder="Jl. Merdeka..." required maxlength="255"
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
                <div>
                    <label for="bf_kota" class="mb-1 block text-xs font-semibold text-[#172033]">Kota</label>
                    <input id="bf_kota" type="text" name="kota" value="{{ old('kota', 'Tanjungpinang') }}" maxlength="100"
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 tabular-nums">
                <div>
                    <label for="bf_buka_wd" class="mb-1 block text-xs font-semibold text-[#172033]">Buka Sen–Kam *</label>
                    <input id="bf_buka_wd" type="time" name="jam_buka_weekday" value="{{ old('jam_buka_weekday', '13:00') }}" required
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
                <div>
                    <label for="bf_tutup_wd" class="mb-1 block text-xs font-semibold text-[#172033]">Tutup Sen–Kam *</label>
                    <input id="bf_tutup_wd" type="time" name="jam_tutup_weekday" value="{{ old('jam_tutup_weekday', '22:00') }}" required
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
                <div>
                    <label for="bf_buka_we" class="mb-1 block text-xs font-semibold text-[#172033]">Buka Jum–Min *</label>
                    <input id="bf_buka_we" type="time" name="jam_buka_weekend" value="{{ old('jam_buka_weekend', '11:00') }}" required
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
                <div>
                    <label for="bf_tutup_we" class="mb-1 block text-xs font-semibold text-[#172033]">Tutup Jum–Min *</label>
                    <input id="bf_tutup_we" type="time" name="jam_tutup_weekend" value="{{ old('jam_tutup_weekend', '22:00') }}" required
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 tabular-nums">
                <div>
                    <label for="bf_slot_mulai" class="mb-1 block text-xs font-semibold text-[#172033]">Slot Awal *</label>
                    <input id="bf_slot_mulai" type="time" name="jam_slot_mulai" value="{{ old('jam_slot_mulai', '08:00') }}" required
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
                <div>
                    <label for="bf_slot_selesai" class="mb-1 block text-xs font-semibold text-[#172033]">Slot Akhir *</label>
                    <input id="bf_slot_selesai" type="time" name="jam_slot_selesai" value="{{ old('jam_slot_selesai', '21:00') }}" required
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
                <div>
                    <label for="bf_wa" class="mb-1 block text-xs font-semibold text-[#172033]">WhatsApp Cabang</label>
                    <input id="bf_wa" type="text" name="no_whatsapp" value="{{ old('no_whatsapp') }}" placeholder="0812..." maxlength="30"
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 font-mono text-xs text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
                <div>
                    <label for="bf_urutan" class="mb-1 block text-xs font-semibold text-[#172033]">Urutan</label>
                    <input id="bf_urutan" type="number" name="urutan" value="{{ old('urutan', $branches->count() + 1) }}" min="1" max="999"
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="bf_maps_url" class="mb-1 block text-xs font-semibold text-[#172033]">Link Google Maps</label>
                    <input id="bf_maps_url" type="url" name="google_maps_url" value="{{ old('google_maps_url') }}"
                        placeholder="https://www.google.com/maps/..."
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 font-mono text-xs text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
                <div>
                    <label for="bf_maps_embed" class="mb-1 block text-xs font-semibold text-[#172033]">Embed Peta Google Maps <span class="font-normal text-slate-400">(URL / &lt;iframe&gt;)</span></label>
                    <input id="bf_maps_embed" type="text" name="google_maps_embed_url" value="{{ old('google_maps_embed_url') }}"
                        placeholder="https://www.google.com/maps/embed?..."
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 font-mono text-xs text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
            </div>

            <div>
                <label for="bf_deskripsi" class="mb-1 block text-xs font-semibold text-[#172033]">Deskripsi Singkat</label>
                <input id="bf_deskripsi" type="text" name="deskripsi" value="{{ old('deskripsi') }}" maxlength="1000"
                    placeholder="Keterangan singkat yang tampil di beranda"
                    class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-4">
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-[#172033] cursor-pointer">
                    <input id="bf_bisa_booking" type="checkbox" name="bisa_booking" value="1" @checked(old('bisa_booking', true))
                        class="rounded border-slate-300 text-[#7b2631] focus:ring-[#7b2631]">
                    <span>Layani Booking Online</span>
                </label>

                <div class="flex items-center gap-2">
                    <button type="button" id="btn-cancel-branch-modal"
                        class="h-9 rounded-lg border border-slate-300 bg-white px-4 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" id="bf_submit_btn"
                        class="h-9 rounded-lg bg-[#172033] px-5 text-xs font-bold text-white transition hover:bg-[#7b2631] cursor-pointer">
                        Simpan Cabang
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const branches = @json($branchesPayload);
    const storeUrl = @json(route('admin.branches.store'));
    const nextOrderDefault = {{ $branches->count() + 1 }};

    const modal = document.getElementById('branch-modal');
    const panel = document.getElementById('branch-modal-panel');
    const titleEl = document.getElementById('branch-modal-title');
    const form = document.getElementById('branch-modal-form');
    const methodInput = document.getElementById('branch-form-method');
    const modeInput = document.getElementById('branch-modal-mode');
    const idInput = document.getElementById('branch-modal-id');
    const submitBtn = document.getElementById('bf_submit_btn');

    const fields = {
        nama_cabang: document.getElementById('bf_nama_cabang'),
        nama_studio: document.getElementById('bf_nama_studio'),
        kode_cabang: document.getElementById('bf_kode_cabang'),
        alamat: document.getElementById('bf_alamat'),
        kota: document.getElementById('bf_kota'),
        jam_buka_weekday: document.getElementById('bf_buka_wd'),
        jam_tutup_weekday: document.getElementById('bf_tutup_wd'),
        jam_buka_weekend: document.getElementById('bf_buka_we'),
        jam_tutup_weekend: document.getElementById('bf_tutup_we'),
        jam_slot_mulai: document.getElementById('bf_slot_mulai'),
        jam_slot_selesai: document.getElementById('bf_slot_selesai'),
        no_whatsapp: document.getElementById('bf_wa'),
        urutan: document.getElementById('bf_urutan'),
        google_maps_url: document.getElementById('bf_maps_url'),
        google_maps_embed_url: document.getElementById('bf_maps_embed'),
        deskripsi: document.getElementById('bf_deskripsi'),
        bisa_booking: document.getElementById('bf_bisa_booking'),
    };

    function showModal() {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        if (panel) {
            panel.classList.remove('panel-reveal');
            void panel.offsetWidth;
            panel.classList.add('panel-reveal');
        }
        document.body.classList.add('overflow-hidden');
    }

    function hideModal() {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.classList.remove('overflow-hidden');
    }

    function openCreate(preserveValues = false) {
        titleEl.textContent = 'Tambah Cabang';
        submitBtn.textContent = 'Simpan Cabang Baru';
        form.action = storeUrl;
        methodInput.value = 'POST';
        modeInput.value = 'create';
        idInput.value = '';
        fields.kode_cabang.disabled = false;

        if (!preserveValues) {
            fields.nama_cabang.value = '';
            fields.nama_studio.value = 'Clicked Picked Studios';
            fields.kode_cabang.value = '';
            fields.alamat.value = '';
            fields.kota.value = 'Tanjungpinang';
            fields.jam_buka_weekday.value = '13:00';
            fields.jam_tutup_weekday.value = '22:00';
            fields.jam_buka_weekend.value = '11:00';
            fields.jam_tutup_weekend.value = '22:00';
            fields.jam_slot_mulai.value = '08:00';
            fields.jam_slot_selesai.value = '21:00';
            fields.no_whatsapp.value = '';
            fields.urutan.value = String(nextOrderDefault);
            fields.google_maps_url.value = '';
            fields.google_maps_embed_url.value = '';
            fields.deskripsi.value = '';
            fields.bisa_booking.checked = true;
        }

        showModal();
        fields.nama_cabang.focus();
    }

    function openEdit(branchId, preserveValues = false) {
        const b = branches[branchId];
        if (!b) return;

        titleEl.textContent = 'Edit Cabang ' + b.nama_cabang;
        submitBtn.textContent = 'Simpan Perubahan';
        form.action = b.update_url;
        methodInput.value = 'PUT';
        modeInput.value = 'edit';
        idInput.value = String(branchId);
        fields.kode_cabang.disabled = true;
        fields.kode_cabang.value = b.kode_cabang || '';

        if (!preserveValues) {
            fields.nama_cabang.value = b.nama_cabang || '';
            fields.nama_studio.value = b.nama_studio || '';
            fields.alamat.value = b.alamat || '';
            fields.kota.value = b.kota || '';
            fields.jam_buka_weekday.value = b.jam_buka_weekday || '13:00';
            fields.jam_tutup_weekday.value = b.jam_tutup_weekday || '22:00';
            fields.jam_buka_weekend.value = b.jam_buka_weekend || '11:00';
            fields.jam_tutup_weekend.value = b.jam_tutup_weekend || '22:00';
            fields.jam_slot_mulai.value = b.jam_slot_mulai || '08:00';
            fields.jam_slot_selesai.value = b.jam_slot_selesai || '21:00';
            fields.no_whatsapp.value = b.no_whatsapp || '';
            fields.urutan.value = String(b.urutan || 1);
            fields.google_maps_url.value = b.google_maps_url || '';
            fields.google_maps_embed_url.value = b.google_maps_embed_url || '';
            fields.deskripsi.value = b.deskripsi || '';
            fields.bisa_booking.checked = Boolean(b.bisa_booking);
        }

        showModal();
        fields.nama_cabang.focus();
    }

    document.getElementById('btn-open-create-branch')?.addEventListener('click', () => openCreate(false));
    document.getElementById('btn-close-branch-modal')?.addEventListener('click', hideModal);
    document.getElementById('btn-cancel-branch-modal')?.addEventListener('click', hideModal);

    document.querySelectorAll('.btn-edit-branch').forEach((btn) => {
        btn.addEventListener('click', () => openEdit(btn.getAttribute('data-edit-branch'), false));
    });

    modal?.addEventListener('click', (e) => {
        if (e.target === modal) hideModal();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !modal.classList.contains('hidden')) hideModal();
    });

    const reopenMode = @json($reopenMode);
    const reopenId = @json($reopenId);
    if (reopenMode === 'edit' && reopenId) {
        openEdit(reopenId, true);
    } else if (reopenMode === 'create') {
        openCreate(true);
    }
})();
</script>
@endpush
