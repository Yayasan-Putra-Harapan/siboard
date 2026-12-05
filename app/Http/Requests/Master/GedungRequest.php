<?php

namespace App\Http\Requests\Master;

use App\Enums\JenisGedung;
use App\Enums\Role;
use App\Models\Gedung;
use App\Support\KolomMaster;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gedung dari Master Data: kode & nama mengikuti Master Data (ditolak bila diubah).
 */
class GedungRequest extends FormRequest
{
    public function gedung(): ?Gedung
    {
        $gedung = $this->route('gedung');

        return $gedung instanceof Gedung ? $gedung : null;
    }

    protected function prepareForValidation(): void
    {
        $gedung = $this->gedung();

        if ($gedung === null || ! $gedung->dariMaster()) {
            return;
        }

        $galat = KolomMaster::perubahan($this->all(), $gedung, $gedung->kolomTerkunci());
        if ($galat !== []) {
            throw ValidationException::withMessages($galat);
        }

        $this->merge(['kode' => $gedung->kode, 'nama' => $gedung->nama]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kode' => ['required', 'string', 'max:30', Rule::unique('gedung', 'kode')->ignore($this->gedung())],
            'nama' => ['required', 'string', 'max:255'],
            'jenis' => ['required', Rule::enum(JenisGedung::class)],
            'peruntukan' => ['nullable', Rule::in(['L', 'P'])],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
            'musyrif_ids' => ['array'],
            'musyrif_ids.*' => ['integer', Rule::exists('users', 'id')->where('role', Role::Musyrif->value)],
        ];
    }
}
