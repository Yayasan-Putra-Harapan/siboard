<?php

namespace App\Http\Requests\Asrama;

use App\Enums\Role;
use App\Services\Referensi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KunjunganRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'siswa_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', Role::Siswa->value)],
            'nama_pengunjung' => ['required', 'string', 'max:255'],
            'hubungan' => ['required', Rule::in(Referensi::HUBUNGAN_PENGUNJUNG)],
            'no_hp' => ['nullable', 'string', 'max:20'],
            'jumlah_orang' => ['required', 'integer', 'min:1', 'max:20'],
            'jadwal' => ['required', 'date'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
