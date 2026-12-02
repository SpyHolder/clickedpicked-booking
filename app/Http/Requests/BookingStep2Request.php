<?php

namespace App\Http\Requests;

use App\Models\Room;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi langkah 2 booking wizard: slot waktu.
 * PRD 4.3 & 10: tanggal tidak lampau & maks 90 hari, jam sesuai slot, jumlah_orang >= 1 dan <= kapasitas.
 */
class BookingStep2Request extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $maxDate = now()->addDays(90)->toDateString();
        $maxCapacity = $this->resolveRoomCapacity();

        return [
            'tanggal_sesi' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:' . $maxDate],
            'jam_mulai' => 'required|date_format:H:i',
            'jumlah_orang' => ['required', 'integer', 'min:1', 'max:' . $maxCapacity],
        ];
    }

    public function messages(): array
    {
        $maxCapacity = $this->resolveRoomCapacity();

        return [
            'tanggal_sesi.required' => 'Tanggal sesi wajib dipilih',
            'tanggal_sesi.date' => 'Format tanggal sesi tidak valid',
            'tanggal_sesi.after_or_equal' => 'Tanggal sesi tidak boleh di masa lalu',
            'tanggal_sesi.before_or_equal' => 'Tanggal sesi maksimal 90 hari ke depan',
            'jam_mulai.required' => 'Jam mulai wajib dipilih',
            'jam_mulai.date_format' => 'Format jam tidak valid',
            'jumlah_orang.required' => 'Jumlah orang wajib diisi',
            'jumlah_orang.integer' => 'Jumlah orang harus berupa angka',
            'jumlah_orang.min' => 'Jumlah orang minimal 1',
            'jumlah_orang.max' => "Jumlah peserta maksimal {$maxCapacity} orang sesuai kapasitas studio",
        ];
    }

    private function resolveRoomCapacity(): int
    {
        $roomId = session('booking_draft.id_room');
        if (!$roomId) {
            return 100;
        }

        return max(1, (int) (Room::find($roomId)?->kapasitas ?? 100));
    }
}
