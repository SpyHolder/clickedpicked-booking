<?php

namespace App\Http\Controllers;

use App\Http\Requests\BranchRequest;
use App\Models\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AdminBranchController extends Controller
{
    public function index(): View
    {
        $branches = Branch::withCount('rooms')
            ->orderBy('urutan')
            ->orderBy('id_branch')
            ->get();

        return view('admin.branch.index', compact('branches'));
    }

    public function store(BranchRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $nextOrder = (int) (Branch::max('urutan') ?? 0) + 1;

        Branch::create([
            'kode_cabang' => $validated['kode_cabang'],
            'nama_cabang' => trim($validated['nama_cabang']),
            'nama_studio' => trim($validated['nama_studio']),
            'alamat' => trim($validated['alamat']),
            'kota' => trim((string) ($validated['kota'] ?? 'Tanjungpinang')) ?: 'Tanjungpinang',
            'deskripsi' => $validated['deskripsi'] ?? null,
            'no_whatsapp' => $validated['no_whatsapp'] ?? null,
            'google_maps_url' => $validated['google_maps_url'] ?? null,
            'google_maps_embed_url' => $validated['google_maps_embed_url'] ?? null,
            'jam_buka_weekday' => $validated['jam_buka_weekday'],
            'jam_tutup_weekday' => $validated['jam_tutup_weekday'],
            'jam_buka_weekend' => $validated['jam_buka_weekend'],
            'jam_tutup_weekend' => $validated['jam_tutup_weekend'],
            'jam_slot_mulai' => $validated['jam_slot_mulai'],
            'jam_slot_selesai' => $validated['jam_slot_selesai'],
            'bisa_booking' => (bool) ($validated['bisa_booking'] ?? false),
            'urutan' => (int) ($validated['urutan'] ?? $nextOrder),
            'is_active' => true,
        ]);

        return redirect()->route('admin.branches.index')
            ->with('success', 'Cabang baru berhasil ditambahkan.');
    }

    public function update(BranchRequest $request, Branch $branch): RedirectResponse
    {
        $validated = $request->validated();

        $branch->update([
            'nama_cabang' => trim($validated['nama_cabang']),
            'nama_studio' => trim($validated['nama_studio']),
            'alamat' => trim($validated['alamat']),
            'kota' => trim((string) ($validated['kota'] ?? 'Tanjungpinang')) ?: 'Tanjungpinang',
            'deskripsi' => $validated['deskripsi'] ?? null,
            'no_whatsapp' => $validated['no_whatsapp'] ?? null,
            'google_maps_url' => $validated['google_maps_url'] ?? null,
            'google_maps_embed_url' => $validated['google_maps_embed_url'] ?? null,
            'jam_buka_weekday' => $validated['jam_buka_weekday'],
            'jam_tutup_weekday' => $validated['jam_tutup_weekday'],
            'jam_buka_weekend' => $validated['jam_buka_weekend'],
            'jam_tutup_weekend' => $validated['jam_tutup_weekend'],
            'jam_slot_mulai' => $validated['jam_slot_mulai'],
            'jam_slot_selesai' => $validated['jam_slot_selesai'],
            'bisa_booking' => (bool) ($validated['bisa_booking'] ?? false),
            'urutan' => (int) ($validated['urutan'] ?? $branch->urutan),
        ]);

        return redirect()->route('admin.branches.index')
            ->with('success', "Info cabang {$branch->nama_cabang} berhasil diperbarui.");
    }

    public function toggle(Branch $branch): RedirectResponse
    {
        $branch->update([
            'is_active' => !$branch->is_active,
        ]);

        $statusLabel = $branch->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('admin.branches.index')
            ->with('success', "Cabang {$branch->nama_cabang} berhasil {$statusLabel}.");
    }
}
