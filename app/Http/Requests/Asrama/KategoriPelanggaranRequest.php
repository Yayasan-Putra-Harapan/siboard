<?php

namespace App\Http\Requests\Asrama;

use App\Enums\TingkatPelanggaran;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KategoriPelanggaranRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:255'],
            'tingkat' => ['required', Rule::enum(TingkatPelanggaran::class)],
            'poin' => ['required', 'integer', 'min:1', 'max:1000'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
