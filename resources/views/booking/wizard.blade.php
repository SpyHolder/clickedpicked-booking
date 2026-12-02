@extends('layouts.app')
@section('title', 'Booking Studio — Langkah 1')
@section('content')
@php
    $selectedRoomId = old('id_room', request()->query('room'));
    $roomsMeta = $rooms->mapWithKeys(function ($r) {
        return [
            $r->id_room => [
                'name' => $r->cabang_label . ' — ' . $r->nama_room,
                'price' => (int) $r->pricePerPerson(),
                'price_formatted' => number_format($r->pricePerPerson(), 0, ',', '.'),
                'kapasitas' => (int) $r->kapasitas,
                'durasi' => $r->sessionDurationMenit(),
                'jeda' => $r->slotIntervalMenit(),
            ],
        ];
    });
@endphp

<section class="py-12 sm:py-16">
    <div class="t-wrap">
        <div class="mx-auto max-w-2xl">

            {{-- 4-Step Animated Line Stepper --}}
            @include('booking.partials.stepper', ['currentStep' => 1])

            @if (!empty($pendingUnpaidBooking))
                <div class="mb-5 flex flex-wrap items-center justify-between gap-4 border border-amber-700/30 bg-amber-50 p-4 text-sm text-amber-950">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">
                            <i class="fa-solid fa-clock-rotate-left mr-1.5 text-amber-700" aria-hidden="true"></i>
                            Anda memiliki jadwal terkunci yang menunggu bukti pembayaran (<span class="font-mono font-bold">{{ $pendingUnpaidBooking->kode_booking }}</span>).
                        </p>
                        <p class="mt-0.5 text-xs text-amber-900">Lanjutkan unggah bukti pembayaran agar jadwal tidak tertunda.</p>
                    </div>
                    <a href="{{ route('booking.payment', $pendingUnpaidBooking->kode_booking) }}"
                        class="t-btn t-btn-primary shrink-0 text-xs py-2 px-4">
                        <span>Lanjutkan Pembayaran</span>
                        <i class="fa-solid fa-arrow-right text-[10px] m-arrow" aria-hidden="true"></i>
                    </a>
                </div>
            @endif

            <div class="border border-[var(--line)] bg-[#faf7f1] p-7 sm:p-10">
                <p class="t-label text-[#7b2631] font-medium">Langkah 1 dari 4 · Reservasi Photo Studio</p>
                <h1 class="t-h2 mt-1">Formulir pemesanan sesi</h1>
                <p class="mt-2 t-body text-[#5c5549]">
                    Lengkapi data pemesan dan pilih ruangan studio.
                </p>

                <form method="POST" action="{{ route('booking.step1') }}" class="mt-8 space-y-5" id="step1-form">
                    @csrf

                    <div>
                        <label for="nama_pelanggan" class="field-label">Nama lengkap pemesan</label>
                        <input id="nama_pelanggan" class="field-input" name="nama_pelanggan" maxlength="100"
                            autocomplete="name"
                            value="{{ old('nama_pelanggan') }}" placeholder="Contoh: Rina Maharani" required>
                        @error('nama_pelanggan')
                            <p class="field-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="no_hp_pelanggan" class="field-label">Nomor WhatsApp aktif</label>
                            <input id="no_hp_pelanggan" type="tel" inputmode="numeric" class="field-input tabular-nums"
                                name="no_hp_pelanggan" value="{{ old('no_hp_pelanggan') }}"
                                placeholder="081234567890" required>
                            <p class="mt-1.5 text-xs text-[#5c5549]">Digunakan untuk pencocokan sesi edit foto.</p>
                            @error('no_hp_pelanggan')
                                <p class="field-error" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="email_pelanggan" class="field-label">Alamat email <span class="text-[#5c5549] font-normal">(opsional)</span></label>
                            <input id="email_pelanggan" type="email" autocomplete="email" class="field-input"
                                name="email_pelanggan" value="{{ old('email_pelanggan') }}"
                                placeholder="nama@email.com">
                            @error('email_pelanggan')
                                <p class="field-error" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="border-t border-[var(--line)] pt-5">
                        <label for="id_room" class="field-label">Ruangan Photo Studio</label>
                        <select class="field-input tabular-nums" name="id_room" id="id_room" required>
                            <option value="">Pilih ruangan studio</option>
                            @foreach ($rooms as $room)
                                <option value="{{ $room->id_room }}" @selected((string) $selectedRoomId === (string) $room->id_room)>
                                    {{ $room->cabang_label }} — {{ $room->nama_room }} (Rp {{ number_format($room->pricePerPerson(), 0, ',', '.') }}/orang · Maks. {{ $room->kapasitas }} org)
                                </option>
                            @endforeach
                        </select>
                        @error('id_room')
                            <p class="field-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Ringkasan Tarif & Ketentuan Studio Terpilih --}}
                    <div id="room-pricing-preview" class="hidden border border-[var(--line)] ground-surface p-4 text-sm tabular-nums space-y-2">
                        <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-[var(--line)] pb-2">
                            <span class="t-label text-[#7b2631] font-medium" id="preview-room-name">Studio</span>
                            <span class="font-semibold text-[#1e1b16]" id="preview-room-price">Rp 0 / orang</span>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-[#5c5549]">
                            <span id="preview-room-duration">Durasi foto &amp; jeda blok</span>
                            <span id="preview-room-capacity">Kapasitas</span>
                        </div>
                    </div>

                    <div class="pt-3">
                        <button id="step1-submit" class="t-btn t-btn-primary w-full" type="submit">
                            <span>Lanjutkan ke Pemilihan Jadwal</span>
                            <i class="fa-solid fa-arrow-right text-xs m-arrow" aria-hidden="true"></i>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
(function () {
    const roomsMeta = @json($roomsMeta);
    const roomSelect = document.querySelector('#id_room');
    const previewBox = document.querySelector('#room-pricing-preview');
    const previewName = document.querySelector('#preview-room-name');
    const previewPrice = document.querySelector('#preview-room-price');
    const previewDuration = document.querySelector('#preview-room-duration');
    const previewCapacity = document.querySelector('#preview-room-capacity');

    function updateRoomPreview(roomId) {
        const meta = roomsMeta[roomId];
        if (!meta || !previewBox) {
            previewBox?.classList.add('hidden');
            return;
        }

        previewName.textContent = meta.name;
        previewPrice.textContent = `Rp ${meta.price_formatted} / orang`;
        previewDuration.textContent = `Sesi foto ${meta.durasi} menit · jeda blok booking ${meta.jeda} menit`;
        previewCapacity.textContent = `1 – ${meta.kapasitas} orang (privat)`;
        previewBox.classList.remove('hidden');
        previewBox.classList.remove('panel-reveal');
        void previewBox.offsetWidth;
        previewBox.classList.add('panel-reveal');
    }

    roomSelect?.addEventListener('change', function () {
        updateRoomPreview(this.value);
    });

    if (roomSelect?.value) {
        updateRoomPreview(roomSelect.value);
    }

    const step1Form = document.querySelector('#step1-form');
    const step1Submit = document.querySelector('#step1-submit');
    let step1Submitting = false;

    step1Form?.addEventListener('submit', function (e) {
        if (step1Submitting) {
            e.preventDefault();
            return;
        }
        if (typeof step1Form.checkValidity === 'function' && !step1Form.checkValidity()) {
            return;
        }
        step1Submitting = true;
        if (step1Submit) {
            step1Submit.disabled = true;
            const span = step1Submit.querySelector('span');
            if (span) span.textContent = 'Menyiapkan pemilihan jadwal...';
        }
    });

    window.addEventListener('pageshow', function () {
        step1Submitting = false;
        if (step1Submit) {
            step1Submit.disabled = false;
            const span = step1Submit.querySelector('span');
            if (span) span.textContent = 'Lanjutkan ke Pemilihan Jadwal';
        }
    });
})();
</script>
@endpush
