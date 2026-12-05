<?php

namespace App\Http\Requests\Asrama;

use App\Enums\Role;
use App\Models\PenghuniKamar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Satu request untuk tiga aksi penghuni, dibedakan oleh nama route:
 *   *.penghuni.store  -> tempatkan siswa ke kamar
 *   *.penghuni.pindah -> pindah kamar
 *   *.penghuni.keluar -> akhiri penempatan
 */
class PenghuniRequest extends FormRequest
{
    public function penghuni(): ?PenghuniKamar
    {
        $penghuni = $this->route('penghuni');

        return $penghuni instanceof PenghuniKamar ? $penghuni : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $penghuni = $this->penghuni();

        if ($penghuni === null) {
            return [
                'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', Role::Siswa->value)],
                'no_kasur' => ['nullable', 'string', 'max:10'],
                'tanggal_masuk' => ['required', 'date', 'before_or_equal:today'],
            ];
        }

        $sejak = 'after_or_equal:'.$penghuni->tanggal_masuk->format('Y-m-d');

        if ($this->routeIs('*pindah')) {
            return [
                'kamar_tujuan_id' => ['required', 'integer', 'exists:kamar,id', Rule::notIn([$penghuni->kamar_id])],
                'tanggal' => ['required', 'date', 'before_or_equal:today', $sejak],
                'no_kasur' => ['nullable', 'string', 'max:10'],
            ];
        }

        return [
            'tanggal_keluar' => ['required', 'date', 'before_or_equal:today', $sejak],
            'alasan_keluar' => ['required', 'string', 'max:255'],
        ];
    }
}
