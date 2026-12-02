<?php

namespace App\Http\Requests;

use App\Enums\RoomStatus;
use App\Models\Room;
use App\Models\RoomPackage;
use App\Utils\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi langkah 1 booking wizard: data diri, studio, paket.
 * Khusus Photo Booth tidak bisa di-booking online (hanya Room Studio).
 */
class BookingStep1Request extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('no_hp_pelanggan')) {
            $this->merge([
                'no_hp_pelanggan' => PhoneNormalizer::normalize($this->no_hp_pelanggan),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'nama_pelanggan' => 'required|string|max:100',
            'no_hp_pelanggan' => ['required', 'string', function ($attribute, $value, $fail) {
                if (!PhoneNormalizer::isValid($value)) {
                    $fail('Format nomor HP tidak valid');
                }
            }],
            'email_pelanggan' => 'nullable|email|max:100',
            'id_room' => ['required', 'exists:rooms,id_room', function ($attribute, $value, $fail) {
                $room = Room::find($value);
                if (!$room || $room->status !== RoomStatus::AKTIF) {
                    $fail('Studio yang dipilih sedang tidak aktif.');
                    return;
                }
                if ($room->isPhotoBooth()) {
                    $fail('Khusus Photo Booth tidak dapat di-booking online. Sistem booking hanya berlaku untuk Room Photo Studio.');
                }
            }],
            'id_package' => ['required', 'exists:room_packages,id_package', function ($attribute, $value, $fail) {
                $package = RoomPackage::find($value);
                if (!$package || !$package->is_active) {
                    $fail('Paket yang dipilih sedang tidak aktif.');
                    return;
                }
                if ((int) $package->id_room !== (int) $this->input('id_room')) {
                    $fail('Paket yang dipilih bukan milik studio tersebut.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return [
            'nama_pelanggan.required' => 'Nama pelanggan wajib diisi',
            'nama_pelanggan.max' => 'Nama pelanggan maksimal 100 karakter',
            'no_hp_pelanggan.required' => 'Nomor HP wajib diisi',
            'email_pelanggan.email' => 'Format email tidak valid',
            'id_room.required' => 'Studio wajib dipilih',
            'id_room.exists' => 'Studio tidak ditemukan',
            'id_package.required' => 'Paket wajib dipilih',
            'id_package.exists' => 'Paket tidak ditemukan',
        ];
    }
}
