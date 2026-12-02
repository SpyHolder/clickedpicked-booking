@extends('layouts.admin')
@section('title', 'Katalog Frame')
@section('content')
@php
    $framesPayload = $frames->mapWithKeys(fn ($f) => [
        $f->id_frame => [
            'id' => $f->id_frame,
            'kode_frame' => $f->kode_frame,
            'nama_frame' => $f->nama_frame,
            'jumlah_slot' => (int) $f->jumlah_slot,
            'deskripsi' => $f->deskripsi,
            'preview_url' => $f->preview_path ? asset('storage/' . $f->preview_path) : null,
            'update_url' => route('admin.frames.update', $f->id_frame),
        ],
    ]);
    $slotGroups = $frames->pluck('jumlah_slot')->unique()->sort()->values();
    $reopenMode = $errors->any() ? old('_modal_mode', '') : '';
    $reopenId = $errors->any() ? old('_modal_id', '') : '';
@endphp

<div class="space-y-5">
    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black tracking-tight text-[#172033]">Katalog Frame</h1>
            <p class="mt-0.5 text-xs text-slate-500">Template contoh frame foto untuk dipilih pelanggan Photo Studio ({{ $frames->count() }} frame).</p>
        </div>
        <button type="button" id="btn-open-create-frame"
            class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#172033] px-4 text-xs font-bold text-white transition hover:bg-[#7b2631] cursor-pointer">
            <i class="fa-solid fa-plus text-[11px]" aria-hidden="true"></i>
            <span>Tambah Frame</span>
        </button>
    </div>

    {{-- Katalog Frame Grid Card --}}
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        @if ($slotGroups->count() > 1)
            <div class="flex gap-1 overflow-x-auto border-b border-slate-200 px-4 pt-2" role="tablist" aria-label="Filter jumlah slot">
                <button type="button" data-slot-filter="all"
                    class="frame-slot-tab whitespace-nowrap border-b-2 border-[#172033] px-3 py-2 text-xs font-bold text-[#172033] transition cursor-pointer">
                    Semua ({{ $frames->count() }})
                </button>
                @foreach ($slotGroups as $slotCount)
                    <button type="button" data-slot-filter="{{ $slotCount }}"
                        class="frame-slot-tab whitespace-nowrap border-b-2 border-transparent px-3 py-2 text-xs font-semibold text-slate-500 transition hover:border-slate-300 hover:text-slate-800 cursor-pointer">
                        {{ $slotCount }} Slot ({{ $frames->where('jumlah_slot', $slotCount)->count() }})
                    </button>
                @endforeach
            </div>
        @endif

        <div class="p-4 sm:p-5">
            @if ($frames->isEmpty())
                <div class="py-12 text-center text-sm text-slate-500">
                    Belum ada template frame. Klik <strong>Tambah Frame</strong> untuk menambah template baru.
                </div>
            @else
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($frames as $frame)
                        <div class="frame-row flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white transition hover:border-slate-300"
                            data-slot-value="{{ $frame->jumlah_slot }}">
                            {{-- Preview Gambar --}}
                            <div class="flex h-52 items-center justify-center border-b border-slate-100 bg-[#f7f4ee]/70 p-4">
                                @if ($frame->preview_path)
                                    <a href="{{ asset('storage/' . $frame->preview_path) }}" target="_blank" rel="noopener noreferrer"
                                        title="Klik untuk lihat ukuran penuh"
                                        class="flex h-full w-full items-center justify-center">
                                        <img src="{{ asset('storage/' . $frame->preview_path) }}" alt="{{ $frame->nama_frame }}"
                                            class="max-h-full w-auto rounded object-contain transition duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] hover:scale-[1.03]">
                                    </a>
                                @else
                                    <div class="flex h-36 w-24 flex-col items-center justify-center gap-1 rounded-md border border-slate-200 p-1.5"
                                        style="background-color: {{ $frame->warna_aksen ?: '#172033' }}">
                                        @for ($s = 1; $s <= min($frame->jumlah_slot, 4); $s++)
                                            <div class="w-full flex-1 rounded-[2px] bg-white/85"></div>
                                        @endfor
                                    </div>
                                @endif
                            </div>

                            {{-- Detail & Aksi --}}
                            <div class="flex flex-1 flex-col p-4">
                                <div class="flex items-start justify-between gap-2.5">
                                    <div class="min-w-0">
                                        <h2 class="truncate text-sm font-bold text-[#172033]">{{ $frame->nama_frame }}</h2>
                                        <p class="mt-0.5 font-mono text-xs text-slate-500">{{ $frame->kode_frame }} · {{ $frame->jumlah_slot }} Slot</p>
                                    </div>
                                    <span class="status-badge {{ $frame->is_active ? 'border border-emerald-200 bg-emerald-50 text-emerald-800' : 'border border-slate-200 bg-slate-100 text-slate-600' }}">
                                        {{ $frame->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </div>

                                @if ($frame->deskripsi)
                                    <p class="mt-2 line-clamp-2 text-xs leading-relaxed text-slate-500">{{ $frame->deskripsi }}</p>
                                @endif

                                <div class="mt-auto pt-3.5">
                                    <div class="flex items-center justify-between gap-2 border-t border-slate-100 pt-3">
                                        <div class="flex items-center gap-1.5">
                                            <button type="button" data-edit-frame="{{ $frame->id_frame }}"
                                                class="btn-edit-frame rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-bold text-[#172033] transition hover:bg-slate-50 cursor-pointer">
                                                Edit
                                            </button>
                                            <form method="POST" action="{{ route('admin.frames.toggle', $frame->id_frame) }}">
                                                @csrf
                                                <button type="submit"
                                                    class="rounded-md border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 cursor-pointer">
                                                    {{ $frame->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                                </button>
                                            </form>
                                        </div>

                                        <form method="POST" action="{{ route('admin.frames.destroy', $frame->id_frame) }}"
                                            onsubmit="return confirm('Hapus frame {{ $frame->kode_frame }} dari katalog?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                class="rounded-md border border-red-200 bg-red-50 px-2.5 py-1.5 text-xs font-semibold text-red-700 transition hover:bg-red-100 cursor-pointer">
                                                Hapus
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>

{{-- Modal Tambah / Edit Frame --}}
<div id="frame-modal"
    class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/45 p-4 backdrop-blur-[2px]"
    role="dialog" aria-modal="true" aria-labelledby="frame-modal-title">
    <div id="frame-modal-panel"
        class="relative flex max-h-[90vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <h2 id="frame-modal-title" class="text-base font-black text-[#172033]">Tambah Frame</h2>
            <button type="button" id="btn-close-frame-modal" aria-label="Tutup modal"
                class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 cursor-pointer">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>

        <form id="frame-modal-form" method="POST" action="{{ route('admin.frames.store') }}" enctype="multipart/form-data"
            class="overflow-y-auto px-5 py-4 space-y-4">
            @csrf
            <input type="hidden" name="_method" id="frame-form-method" value="POST">
            <input type="hidden" name="_modal_mode" id="frame-modal-mode" value="{{ old('_modal_mode', 'create') }}">
            <input type="hidden" name="_modal_id" id="frame-modal-id" value="{{ old('_modal_id', '') }}">

            @if ($errors->any())
                <div class="rounded-lg border border-red-200 bg-red-50 px-3.5 py-2.5 text-xs text-red-800">
                    <ul class="list-disc pl-4 space-y-0.5">
                        @foreach ($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="ff_kode_frame" class="mb-1 block text-xs font-semibold text-[#172033]">Kode Frame *</label>
                    <input id="ff_kode_frame" type="text" name="kode_frame" value="{{ old('kode_frame') }}"
                        placeholder="FR-07" required maxlength="50"
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 font-mono text-sm uppercase text-[#172033] focus:border-[#7b2631] focus:outline-none">
                </div>
                <div>
                    <label for="ff_jumlah_slot" class="mb-1 block text-xs font-semibold text-[#172033]">Jumlah Slot Foto *</label>
                    <select id="ff_jumlah_slot" name="jumlah_slot" required
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
                        @foreach ([1, 2, 3, 4, 6, 8] as $slot)
                            <option value="{{ $slot }}" @selected(old('jumlah_slot', 2) == $slot)>{{ $slot }} Slot Foto</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label for="ff_nama_frame" class="mb-1 block text-xs font-semibold text-[#172033]">Nama Desain Frame *</label>
                <input id="ff_nama_frame" type="text" name="nama_frame" value="{{ old('nama_frame') }}"
                    placeholder="Contoh: Korean Pastel Strip" required maxlength="100"
                    class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
            </div>

            <div>
                <label for="ff_preview" class="mb-1 block text-xs font-semibold text-[#172033]">
                    Gambar Contoh Template <span class="font-normal text-slate-400">(JPG/PNG/WEBP/SVG)</span>
                </label>
                <div class="flex items-center gap-3">
                    <img id="ff_preview_thumb" alt="Preview frame saat ini"
                        class="hidden h-14 w-10 shrink-0 rounded-md border border-slate-200 bg-slate-50 object-contain">
                    <input id="ff_preview" type="file" name="preview" accept=".jpg,.jpeg,.png,.webp,.svg"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-[#172033] hover:file:bg-slate-200">
                </div>
            </div>

            <div>
                <label for="ff_deskripsi" class="mb-1 block text-xs font-semibold text-[#172033]">Deskripsi Singkat</label>
                <input id="ff_deskripsi" type="text" name="deskripsi" value="{{ old('deskripsi') }}" maxlength="255"
                    placeholder="Contoh: Strip 3 foto vertikal minimalis"
                    class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-[#172033] focus:border-[#7b2631] focus:outline-none">
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4">
                <button type="button" id="btn-cancel-frame-modal"
                    class="h-9 rounded-lg border border-slate-300 bg-white px-4 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer">
                    Batal
                </button>
                <button type="submit" id="ff_submit_btn"
                    class="h-9 rounded-lg bg-[#172033] px-5 text-xs font-bold text-white transition hover:bg-[#7b2631] cursor-pointer">
                    Simpan Frame
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const frames = @json($framesPayload);
    const storeUrl = @json(route('admin.frames.store'));

    const modal = document.getElementById('frame-modal');
    const panel = document.getElementById('frame-modal-panel');
    const titleEl = document.getElementById('frame-modal-title');
    const form = document.getElementById('frame-modal-form');
    const methodInput = document.getElementById('frame-form-method');
    const modeInput = document.getElementById('frame-modal-mode');
    const idInput = document.getElementById('frame-modal-id');
    const submitBtn = document.getElementById('ff_submit_btn');
    const thumbEl = document.getElementById('ff_preview_thumb');

    const fields = {
        kode_frame: document.getElementById('ff_kode_frame'),
        jumlah_slot: document.getElementById('ff_jumlah_slot'),
        nama_frame: document.getElementById('ff_nama_frame'),
        preview: document.getElementById('ff_preview'),
        deskripsi: document.getElementById('ff_deskripsi'),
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

    function ensureSlotOption(val) {
        const strVal = String(val);
        if (!Array.from(fields.jumlah_slot.options).some((o) => o.value === strVal)) {
            const opt = document.createElement('option');
            opt.value = strVal;
            opt.textContent = strVal + ' Slot Foto';
            fields.jumlah_slot.appendChild(opt);
        }
        fields.jumlah_slot.value = strVal;
    }

    function openCreate(preserveValues = false) {
        titleEl.textContent = 'Tambah Frame';
        submitBtn.textContent = 'Simpan Frame';
        form.action = storeUrl;
        methodInput.value = 'POST';
        modeInput.value = 'create';
        idInput.value = '';
        thumbEl.classList.add('hidden');
        thumbEl.removeAttribute('src');

        if (!preserveValues) {
            fields.kode_frame.value = '';
            ensureSlotOption(2);
            fields.nama_frame.value = '';
            fields.preview.value = '';
            fields.deskripsi.value = '';
        }

        showModal();
        fields.kode_frame.focus();
    }

    function openEdit(frameId, preserveValues = false) {
        const f = frames[frameId];
        if (!f) return;

        titleEl.textContent = 'Edit Frame ' + f.kode_frame;
        submitBtn.textContent = 'Simpan Perubahan';
        form.action = f.update_url;
        methodInput.value = 'PUT';
        modeInput.value = 'edit';
        idInput.value = String(frameId);

        if (f.preview_url) {
            thumbEl.src = f.preview_url;
            thumbEl.classList.remove('hidden');
        } else {
            thumbEl.classList.add('hidden');
            thumbEl.removeAttribute('src');
        }

        if (!preserveValues) {
            fields.kode_frame.value = f.kode_frame || '';
            ensureSlotOption(f.jumlah_slot || 2);
            fields.nama_frame.value = f.nama_frame || '';
            fields.preview.value = '';
            fields.deskripsi.value = f.deskripsi || '';
        }

        showModal();
        fields.nama_frame.focus();
    }

    document.getElementById('btn-open-create-frame')?.addEventListener('click', () => openCreate(false));
    document.getElementById('btn-close-frame-modal')?.addEventListener('click', hideModal);
    document.getElementById('btn-cancel-frame-modal')?.addEventListener('click', hideModal);

    fields.preview?.addEventListener('change', () => {
        const file = fields.preview.files?.[0];
        if (file) {
            thumbEl.src = URL.createObjectURL(file);
            thumbEl.classList.remove('hidden');
        }
    });

    document.querySelectorAll('.btn-edit-frame').forEach((btn) => {
        btn.addEventListener('click', () => openEdit(btn.getAttribute('data-edit-frame'), false));
    });

    modal?.addEventListener('click', (e) => {
        if (e.target === modal) hideModal();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !modal.classList.contains('hidden')) hideModal();
    });

    // Filter slot tabs
    const tabs = document.querySelectorAll('.frame-slot-tab');
    const rows = document.querySelectorAll('.frame-row');
    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const filter = tab.getAttribute('data-slot-filter');
            tabs.forEach((t) => {
                t.className = 'frame-slot-tab whitespace-nowrap border-b-2 border-transparent px-3 py-2 text-xs font-semibold text-slate-500 transition hover:border-slate-300 hover:text-slate-800 cursor-pointer';
            });
            tab.className = 'frame-slot-tab whitespace-nowrap border-b-2 border-[#172033] px-3 py-2 text-xs font-bold text-[#172033] transition cursor-pointer';

            rows.forEach((row) => {
                const match = filter === 'all' || row.getAttribute('data-slot-value') === filter;
                row.classList.toggle('hidden', !match);
            });
        });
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
