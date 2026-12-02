<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi pembaruan pengaturan studio (QRIS dan template pesan WhatsApp).
 */
class SettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'qris_image' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:2048',
            'remove_qris' => 'nullable|boolean',
            'wa_template_booking_pending' => 'required|string|max:1000',
            'wa_template_booking_confirmed' => 'required|string|max:1000',
            'wa_template_booking_rejected' => 'required|string|max:1000',
            'wa_template_edit_delivery' => 'required|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'qris_image.file' => 'Gambar QRIS harus berupa berkas yang valid.',
            'qris_image.mimes' => 'Gambar QRIS harus berformat JPG, JPEG, PNG, atau WEBP.',
            'qris_image.max' => 'Ukuran gambar QRIS maksimal 2 MB.',
            'wa_template_booking_pending.required' => 'Template WhatsApp booking pending wajib diisi.',
            'wa_template_booking_pending.max' => 'Template WhatsApp maksimal 1000 karakter.',
            'wa_template_booking_confirmed.required' => 'Template WhatsApp booking dikonfirmasi wajib diisi.',
            'wa_template_booking_confirmed.max' => 'Template WhatsApp maksimal 1000 karakter.',
            'wa_template_booking_rejected.required' => 'Template WhatsApp bukti bayar ditolak wajib diisi.',
            'wa_template_booking_rejected.max' => 'Template WhatsApp maksimal 1000 karakter.',
            'wa_template_edit_delivery.required' => 'Template WhatsApp pengiriman hasil edit wajib diisi.',
            'wa_template_edit_delivery.max' => 'Template WhatsApp maksimal 1000 karakter.',
        ];
    }
}
