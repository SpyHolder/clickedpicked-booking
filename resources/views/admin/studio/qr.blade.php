@extends('layouts.admin')
@section('title', 'QR Studio — ' . $room->nama_room)
@section('content')
@php
    $qrTargetUrl = $qrTargetUrl ?? route('edit-foto.form', $room->id_room);
    $isActive = $room->status->value === 'aktif';
@endphp
<div class="mx-auto max-w-2xl space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
        <div>
            <h1 class="text-2xl font-black tracking-tight text-[#172033]">QR Code Edit Foto</h1>
            <p class="mt-0.5 text-xs text-slate-500">Kartu QR siap cetak &amp; unduh untuk meja {{ $room->nama_room }} ({{ $room->cabang_label }}).</p>
        </div>
        <a href="{{ route('admin.studio.index') }}" class="rounded-md border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">
            <i class="fa-solid fa-arrow-left mr-1" aria-hidden="true"></i> Kembali
        </a>
    </div>

    <div id="printable-qr-card" class="rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-2xs print:border-0 print:shadow-none">
        <div class="flex justify-center">
            <img src="{{ asset('assets/img/clicked-picked-logo.png') }}" alt="Clicked Picked Studios" class="h-8 w-auto object-contain">
        </div>
        <p class="mt-3 text-xs font-bold uppercase tracking-[0.2em] text-[#7b2631]">
            Cabang {{ $room->cabang_label }}
        </p>
        <h2 class="mt-1 text-2xl font-black text-[#172033]">{{ $room->nama_room }} ({{ $room->jenis_room_label }})</h2>
        <p class="mt-1 text-xs text-slate-500">Pindai QR di bawah ini menggunakan kamera HP untuk memilih frame &amp; mengirim kode foto</p>

        <div class="mt-3 flex justify-center print:hidden">
            <span class="status-badge {{ $isActive ? 'border border-emerald-200 bg-emerald-50 text-emerald-800' : 'border border-amber-200 bg-amber-50 text-amber-900' }}">
                <i class="fa-solid {{ $isActive ? 'fa-circle-check' : 'fa-circle-pause' }} text-[10px]" aria-hidden="true"></i>
                {{ $isActive ? 'Formulir Aktif & Siap Dipindai' : 'Studio Nonaktif — Form Terkunci Sementara' }}
            </span>
        </div>

        <div class="mx-auto my-6 flex h-64 w-64 items-center justify-center rounded-xl border border-slate-200 bg-white p-3 shadow-2xs"
            role="img"
            aria-label="QR Code menuju formulir edit foto {{ $room->nama_room }}">
            {!! $qrSvg !!}
        </div>

        <div class="mx-auto max-w-md rounded-md border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700">
            <span class="block font-bold text-slate-500">URL Tujuan Pemindaian QR:</span>
            <code id="qr-url-text" class="mt-1 block break-all font-mono text-xs font-bold text-[#172033]">{{ $qrTargetUrl }}</code>
        </div>

        <div class="mt-6 flex flex-wrap justify-center gap-2.5 print:hidden">
            <a href="{{ route('admin.studio.qr.download', [$room->id_room, 'format' => 'png']) }}"
                class="inline-flex items-center rounded-md bg-[#7b2631] px-4 py-2.5 text-xs font-bold text-white hover:bg-[#9c2e3c]">
                <i class="fa-solid fa-download mr-1.5" aria-hidden="true"></i> Unduh PNG (Siap Cetak)
            </a>
            <a href="{{ route('admin.studio.qr.download', [$room->id_room, 'format' => 'svg']) }}"
                class="inline-flex items-center rounded-md border border-slate-300 bg-white px-4 py-2.5 text-xs font-bold text-[#172033] hover:bg-slate-50">
                <i class="fa-solid fa-vector-square mr-1.5" aria-hidden="true"></i> Unduh SVG
            </a>
            <button type="button" onclick="window.print()" class="inline-flex items-center rounded-md bg-[#172033] px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800 cursor-pointer">
                <i class="fa-solid fa-print mr-1.5" aria-hidden="true"></i> Cetak Kartu QR
            </button>
            <button type="button" id="copy-qr-url" class="inline-flex items-center rounded-md border border-slate-300 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer">
                <i class="fa-solid fa-copy mr-1.5" aria-hidden="true"></i> Salin URL
            </button>
            <a href="{{ $qrTargetUrl }}" target="_blank" class="inline-flex items-center rounded-md bg-[#f4ede3] px-4 py-2.5 text-xs font-bold text-[#2b2723] hover:bg-[#e6dcce]">
                Buka Form <i class="fa-solid fa-arrow-up-right-from-square ml-1.5 text-[10px]" aria-hidden="true"></i>
            </a>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('copy-qr-url')?.addEventListener('click', function () {
    const url = document.getElementById('qr-url-text')?.textContent?.trim();
    if (!url) return;
    navigator.clipboard?.writeText(url);
    const original = this.innerHTML;
    this.innerHTML = '<i class="fa-solid fa-check mr-1.5" aria-hidden="true"></i> URL Tersalin!';
    setTimeout(() => { this.innerHTML = original; }, 2000);
});
</script>
@endpush
