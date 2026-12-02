<div class="space-y-3 md:hidden">
    @forelse($roomList as $room)
        @php
            $isActive = $room->status->value === 'aktif';
            $isBooth = $room->isPhotoBooth();
            $pricePerPerson = $room->pricePerPerson();
        @endphp
        <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-2xs space-y-3">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#f3f0e8] font-mono text-xs font-black text-[#172033]">
                        #{{ $room->id_room }}
                    </span>
                    <div class="min-w-0">
                        <p class="truncate font-black text-[#172033]">{{ $room->nama_room }}</p>
                        <p class="text-[11px] font-semibold text-slate-500">
                            {{ $isBooth ? 'Photo Booth · Walk-In' : 'Photo Studio · Booking Online' }} · Maks. {{ $room->kapasitas }} org
                        </p>
                    </div>
                </div>
                <span class="status-badge {{ $isActive ? 'border border-emerald-200 bg-emerald-100 text-emerald-900' : 'border border-slate-200 bg-slate-100 text-slate-600' }}">
                    {{ $room->status->label() }}
                </span>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2.5 text-xs">
                <div>
                    @if ($pricePerPerson > 0)
                        <span class="font-black text-[#7b2631]">Rp {{ number_format($pricePerPerson, 0, ',', '.') }}/org</span>
                    @else
                        <span class="font-semibold text-slate-500">Tarif Rp 0</span>
                    @endif
                    @if (!$isBooth)
                        <span class="text-slate-500"> · {{ $room->sessionDurationMenit() }}m / jeda {{ $room->slotIntervalMenit() }}m</span>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <a class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-bold text-[#172033]"
                        href="{{ route('admin.studio.edit', $room->id_room) }}">
                        <i class="fa-solid fa-pen-to-square mr-1 text-slate-500"></i> Edit
                    </a>
                    <a class="rounded-md bg-[#cbbb9e] px-2.5 py-1.5 text-xs font-bold text-[#172033]"
                        href="{{ route('admin.studio.qr', $room->id_room) }}">
                        <i class="fa-solid fa-qrcode mr-1 text-slate-700"></i> QR
                    </a>
                    <form method="POST" action="{{ route('admin.studio.status', $room->id_room) }}" class="inline"
                        @if($isActive)
                            onsubmit="return confirm('Nonaktifkan {{ $room->nama_room }}? Formulir edit foto QR untuk studio ini juga akan dinonaktifkan.');"
                        @endif>
                        @csrf
                        @method('PATCH')
                        <button type="submit"
                            class="rounded-md px-2.5 py-1.5 text-xs font-bold cursor-pointer {{ $isActive ? 'border border-amber-300 bg-amber-50 text-amber-900' : 'bg-emerald-600 text-white' }}">
                            {{ $isActive ? 'Nonaktifkan' : 'Aktifkan' }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @empty
        <div class="rounded-lg border border-slate-200 bg-white px-4 py-10 text-center text-sm text-slate-500">
            <p class="font-bold text-slate-700">Belum ada ruangan untuk Cabang {{ $cabangName }}.</p>
            <a href="{{ route('admin.studio.create', ['cabang' => $cabangCode ?? ($cabangName === 'Jalan Merdeka' ? 'jalan_merdeka' : 'batu_lima')]) }}"
                class="mt-3 inline-block rounded-md bg-[#172033] px-4 py-2 text-xs font-bold text-white hover:bg-slate-800">
                <i class="fa-solid fa-plus mr-1"></i> Tambah Ruangan di {{ $cabangName }}
            </a>
        </div>
    @endforelse
</div>

<div class="hidden md:block overflow-hidden rounded-lg border border-slate-200 bg-white shadow-2xs">
    <div class="overflow-x-auto">
        <table class="w-full border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-slate-200 bg-slate-50/70 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <th class="px-3.5 py-3">Ruangan</th>
                    <th class="px-3.5 py-3">Jenis</th>
                    <th class="px-3.5 py-3">Tarif &amp; Sesi</th>
                    <th class="px-3.5 py-3">Status</th>
                    <th class="px-3.5 py-3 text-right">Aksi Manajemen</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @forelse($roomList as $room)
                    @php
                        $isActive = $room->status->value === 'aktif';
                        $isBooth = $room->isPhotoBooth();
                        $pricePerPerson = $room->pricePerPerson();
                    @endphp
                    <tr class="transition hover:bg-slate-50/70">
                        <td class="px-3.5 py-3.5 align-middle">
                            <div class="flex items-center gap-2.5">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#f3f0e8] font-mono text-xs font-black text-[#172033]">
                                    #{{ $room->id_room }}
                                </span>
                                <div class="min-w-0">
                                    <p class="font-black text-[#172033]">{{ $room->nama_room }}</p>
                                    <p class="text-[11px] font-semibold text-slate-500">Maks. {{ $room->kapasitas }} orang</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-3.5 py-3.5 align-middle">
                            @if ($isBooth)
                                <span class="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-[11px] font-bold text-amber-900">
                                    <i class="fa-solid fa-cubes text-amber-700"></i> Photo Booth
                                </span>
                                <span class="block mt-1 text-[11px] font-semibold text-slate-500">Khusus Walk-In</span>
                            @else
                                <span class="inline-flex items-center gap-1 rounded-full border border-sky-200 bg-sky-50 px-2.5 py-0.5 text-[11px] font-bold text-sky-900">
                                    <i class="fa-solid fa-camera text-sky-700"></i> Photo Studio
                                </span>
                                <span class="block mt-1 text-[11px] font-semibold text-emerald-700">Bisa Booking Online</span>
                            @endif
                        </td>
                        <td class="px-3.5 py-3.5 align-middle">
                            @if ($pricePerPerson > 0)
                                <p class="font-black text-[#7b2631]">Rp {{ number_format($pricePerPerson, 0, ',', '.') }} <span class="text-[11px] font-semibold text-slate-500">/ org</span></p>
                            @else
                                <p class="text-xs font-semibold text-slate-500">Rp 0 (Walk-In)</p>
                            @endif
                            @if ($isBooth)
                                <p class="mt-0.5 text-[11px] text-slate-400">Pilih di layar PC</p>
                            @else
                                <p class="mt-0.5 text-[11px] text-slate-500">{{ $room->sessionDurationMenit() }} mnt · jeda {{ $room->slotIntervalMenit() }} mnt</p>
                            @endif
                        </td>
                        <td class="px-3.5 py-3.5 align-middle">
                            <span class="status-badge {{ $isActive ? 'border border-emerald-200 bg-emerald-100 text-emerald-900' : 'border border-slate-200 bg-slate-100 text-slate-600' }}">
                                {{ $room->status->label() }}
                            </span>
                        </td>
                        <td class="px-3.5 py-3.5 text-right align-middle">
                            <div class="inline-flex items-center gap-1.5">
                                <a class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-bold text-[#172033] transition hover:bg-slate-50"
                                    href="{{ route('admin.studio.edit', $room->id_room) }}" title="Edit Tarif, Durasi & Galeri Foto">
                                    <i class="fa-solid fa-pen-to-square mr-1 text-slate-500"></i> Edit
                                </a>
                                <a class="rounded-md bg-[#cbbb9e] px-2.5 py-1.5 text-xs font-bold text-[#172033] transition hover:bg-[#b9a688]"
                                    href="{{ route('admin.studio.qr', $room->id_room) }}" title="QR Code Edit Foto">
                                    <i class="fa-solid fa-qrcode mr-1 text-slate-700"></i> QR
                                </a>
                                <form method="POST" action="{{ route('admin.studio.status', $room->id_room) }}" class="inline"
                                    @if($isActive)
                                        onsubmit="return confirm('Nonaktifkan {{ $room->nama_room }}? Formulir edit foto QR untuk studio ini juga akan dinonaktifkan.');"
                                    @endif>
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit"
                                        class="rounded-md px-2.5 py-1.5 text-xs font-bold transition cursor-pointer {{ $isActive ? 'border border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-100' : 'bg-emerald-600 text-white hover:bg-emerald-700' }}">
                                        {{ $isActive ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-12 text-center text-sm text-slate-500">
                            <p class="font-bold text-slate-700">Belum ada ruangan untuk Cabang {{ $cabangName }}.</p>
                            <a href="{{ route('admin.studio.create', ['cabang' => $cabangCode ?? ($cabangName === 'Jalan Merdeka' ? 'jalan_merdeka' : 'batu_lima')]) }}"
                                class="mt-3 inline-block rounded-md bg-[#172033] px-4 py-2 text-xs font-bold text-white hover:bg-slate-800">
                                <i class="fa-solid fa-plus mr-1"></i> Tambah Ruangan di {{ $cabangName }}
                            </a>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>