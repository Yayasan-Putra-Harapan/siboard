<?php

namespace App\Http\Requests\Asrama;

use App\Enums\Role;
use App\Enums\StatusKesehatan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KesehatanRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'siswa_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', Role::Siswa->value)],
            'tanggal' => ['required', 'date', 'before_or_equal:now'],
            'keluhan' => ['required', 'string', 'max:2000'],
            'suhu' => ['nullable', 'numeric', 'between:30,45'],
            'tindakan' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::enum(StatusKesehatan::class)],
            // Beri izin sakit (tidak wajib presensi) sampai waktu ini. Hanya untuk istirahat / dirujuk.
            'izin_sakit_sampai' => [
                'nullable', 'date', 'after:tanggal',
                Rule::prohibitedIf(! in_array($this->input('status'), [StatusKesehatan::Istirahat->value, StatusKesehatan::Dirujuk->value], true)),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'izin_sakit_sampai.after' => 'Izin sakit harus berakhir setelah waktu catatan.',
            'izin_sakit_sampai.prohibited' => 'Izin sakit hanya untuk status istirahat atau dirujuk.',
        ];
    }
}
