<?php

namespace App\Http\Requests\Asrama;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PelanggaranRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'siswa_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', Role::Siswa->value)],
            'kategori_pelanggaran_id' => ['required', 'integer', Rule::exists('kategori_pelanggaran', 'id')->where('is_active', true)],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
