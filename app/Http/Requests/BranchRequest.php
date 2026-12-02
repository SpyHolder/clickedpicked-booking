<?php

namespace App\Http\Requests;

use App\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $embedUrl = Branch::extractEmbedSrc($this->input('google_maps_embed_url'));

        $payload = [
            'google_maps_embed_url' => $embedUrl,
            'bisa_booking' => $this->boolean('bisa_booking'),
        ];

        if ($this->isMethod('POST')) {
            $rawCode = trim((string) $this->input('kode_cabang', ''));
            $source = $rawCode !== '' ? $rawCode : (string) $this->input('nama_cabang', '');
            $payload['kode_cabang'] = Str::slug($source, '_');
        }

        $this->merge($payload);
    }

    public function rules(): array
    {
        $branchId = $this->route('branch')?->id_branch;

        $rules = [
            'nama_cabang' => 'required|string|max:100',
            'nama_studio' => 'required|string|max:120',
            'alamat' => 'required|string|max:255',
            'kota' => 'nullable|string|max:100',
            'deskripsi' => 'nullable|string|max:1000',
            'no_whatsapp' => 'nullable|string|max:30',
            'google_maps_url' => 'nullable|url|max:2000',
            'google_maps_embed_url' => 'nullable|url|max:2000',
            'jam_buka_weekday' => 'required|date_format:H:i',
            'jam_tutup_weekday' => 'required|date_format:H:i',
            'jam_buka_weekend' => 'required|date_format:H:i',
            'jam_tutup_weekend' => 'required|date_format:H:i',
            'jam_slot_mulai' => 'required|date_format:H:i',
            'jam_slot_selesai' => 'required|date_format:H:i',
            'bisa_booking' => 'boolean',
            'urutan' => 'nullable|integer|min:1|max:999',
        ];

        if ($this->isMethod('POST')) {
            $rules['kode_cabang'] = [
                'required',
                'string',
                'max:50',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('branches', 'kode_cabang')->ignore($branchId, 'id_branch'),
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'kode_cabang.unique' => 'Kode cabang sudah digunakan.',
            'kode_cabang.regex' => 'Kode cabang hanya boleh huruf kecil, angka, dan garis bawah (_).',
            'nama_cabang.required' => 'Nama cabang wajib diisi.',
            'nama_studio.required' => 'Nama studio tampil wajib diisi.',
            'alamat.required' => 'Alamat cabang wajib diisi.',
            'google_maps_url.url' => 'Tautan Google Maps harus berupa URL yang valid.',
            'google_maps_embed_url.url' => 'Embed Google Maps harus berupa URL atau tag <iframe> yang valid.',
            'jam_buka_weekday.date_format' => 'Format jam buka weekday harus HH:MM.',
            'jam_tutup_weekday.date_format' => 'Format jam tutup weekday harus HH:MM.',
            'jam_buka_weekend.date_format' => 'Format jam buka weekend harus HH:MM.',
            'jam_tutup_weekend.date_format' => 'Format jam tutup weekend harus HH:MM.',
            'jam_slot_mulai.date_format' => 'Format jam awal slot booking harus HH:MM.',
            'jam_slot_selesai.date_format' => 'Format jam akhir slot booking harus HH:MM.',
        ];
    }
}
