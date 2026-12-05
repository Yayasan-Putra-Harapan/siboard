<?php

namespace App\Http\Requests\Presensi;

use App\Enums\Kehadiran;
use App\Models\KoreksiKehadiran;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Koreksi manual satu (orang, sesi, tanggal). Batas H+n & hak akses diperiksa LayananKoreksi. */
class KoreksiKehadiranRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'sesi_presensi_id' => ['required', 'integer', Rule::exists('sesi_presensi', 'id')],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(array_map(fn (Kehadiran $k) => $k->value, KoreksiKehadiran::STATUS))],
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'Pilih Hadir, Izin, Sakit, atau Alpa.',
            'alasan.required' => 'Alasan koreksi wajib diisi (mis. HP rusak, GPS gagal padahal hadir).',
            'alasan.min' => 'Tulis alasan yang jelas (minimal 5 huruf).',
        ];
    }
}
