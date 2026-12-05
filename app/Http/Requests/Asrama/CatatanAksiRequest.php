<?php

namespace App\Http\Requests\Asrama;

use Illuminate\Foundation\Http\FormRequest;

/** Catatan opsional saat memproses aksi (izin ditolak wajib diisi, diperiksa di AlurIzin). */
class CatatanAksiRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['catatan' => ['nullable', 'string', 'max:1000']];
    }

    public function catatan(): ?string
    {
        $catatan = $this->validated('catatan');

        return is_string($catatan) ? $catatan : null;
    }
}
