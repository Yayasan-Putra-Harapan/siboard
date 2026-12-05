<?php

namespace App\Http\Requests\Asrama;

use App\Enums\StatusPembinaan;
use App\Models\Pelanggaran;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PembinaanRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $pelanggaran = $this->route('pelanggaran');
        $sejak = $pelanggaran instanceof Pelanggaran ? ['after_or_equal:'.$pelanggaran->tanggal->format('Y-m-d')] : [];

        return [
            'tanggal' => ['required', 'date', 'before_or_equal:today', ...$sejak],
            'tindakan' => ['required', 'string', 'max:2000'],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'status_pembinaan' => ['required', Rule::in([StatusPembinaan::Proses->value, StatusPembinaan::Selesai->value])],
        ];
    }
}
