<?php

namespace App\Http\Requests\Asrama;

use App\Enums\JenisGedung;
use App\Models\Kamar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KamarRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $kamar = $this->route('kamar');

        return [
            'gedung_id' => ['required', 'integer', Rule::exists('gedung', 'id')->where('jenis', JenisGedung::Asrama->value)],
            'nama' => [
                'required', 'string', 'max:50',
                Rule::unique('kamar', 'nama')
                    ->where('gedung_id', $this->integer('gedung_id'))
                    ->ignore($kamar instanceof Kamar ? $kamar : null),
            ],
            'lantai' => ['nullable', 'integer', 'min:0', 'max:50'],
            'kapasitas' => ['required', 'integer', 'min:1', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
