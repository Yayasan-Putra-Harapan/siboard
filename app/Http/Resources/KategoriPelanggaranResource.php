<?php

namespace App\Http\Resources;

use App\Models\KategoriPelanggaran;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KategoriPelanggaranResource extends JsonResource
{
    public function __construct(private readonly KategoriPelanggaran $kategori)
    {
        parent::__construct($kategori);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $k = $this->kategori;

        return [
            'id' => $k->id,
            'nama' => $k->nama,
            'tingkat' => $k->tingkat->value,
            'tingkat_label' => $k->tingkat->label(),
            'poin' => $k->poin,
            'keterangan' => $k->keterangan,
            'is_active' => $k->is_active,
            'dipakai' => $this->whenCounted('pelanggaran'),
        ];
    }
}
