<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi studio (admin create/update).
 */
class RoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (!$this->has('cabang') || empty($this->cabang)) {
            $this->merge(['cabang' => 'batu_lima']);
        }
    }

    public function rules(): array
    {
        return [
            'nama_room' => 'required|string|max:100',
            'cabang' => 'required|string|in:batu_lima,jalan_merdeka',
            'jenis_room' => 'required|string|max:50',
            'deskripsi' => 'nullable|string',
            'kapasitas' => 'required|integer|min:1',
            'harga_per_orang' => 'nullable|numeric|min:0',
            'durasi_menit' => 'nullable|integer|min:1|max:240',
            'jeda_booking_menit' => 'nullable|integer|min:1|max:240',
        ];
    }

    public function messages(): array
    {
        return [
            'nama_room.required' => 'Nama studio wajib diisi (contoh: Room 1)',
            'nama_room.max' => 'Nama studio maksimal 100 karakter',
            'cabang.required' => 'Pilih cabang studio',
            'cabang.in' => 'Cabang yang dipilih tidak valid (pilih Batu 5 atau Jalan Merdeka)',
            'jenis_room.required' => 'Pilih jenis studio',
            'kapasitas.required' => 'Kapasitas maksimal wajib diisi',
            'kapasitas.integer' => 'Kapasitas harus berupa angka',
            'kapasitas.min' => 'Kapasitas minimal 1 orang',
            'harga_per_orang.numeric' => 'Tarif per orang harus berupa angka',
            'harga_per_orang.min' => 'Tarif per orang tidak boleh negatif',
            'durasi_menit.integer' => 'Durasi sesi foto harus berupa angka menit',
            'durasi_menit.min' => 'Durasi sesi foto minimal 1 menit',
            'durasi_menit.max' => 'Durasi sesi foto maksimal 240 menit',
            'jeda_booking_menit.integer' => 'Jeda booking harus berupa angka menit',
            'jeda_booking_menit.min' => 'Jeda booking minimal 1 menit',
            'jeda_booking_menit.max' => 'Jeda booking maksimal 240 menit',
        ];
    }
}
