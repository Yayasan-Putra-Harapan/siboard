<?php

namespace App\Http\Resources;

use App\Models\Kamar;
use App\Models\PenghuniKamar;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KamarResource extends JsonResource
{
    public function __construct(private readonly Kamar $kamar)
    {
        parent::__construct($kamar);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $k = $this->kamar;

        return [
            'id' => $k->id,
            'gedung_id' => $k->gedung_id,
            'gedung' => $this->whenLoaded('gedung', fn () => [
                'id' => $k->gedung->id,
                'kode' => $k->gedung->kode,
                'nama' => $k->gedung->nama,
                'peruntukan' => $k->gedung->peruntukan,
            ]),
            'nama' => $k->nama,
            'lantai' => $k->lantai,
            'kapasitas' => $k->kapasitas,
            'keterangan' => $k->keterangan,
            'is_active' => $k->is_active,
            'terisi' => $this->whenCounted('penghuniAktif'),
            'penghuni' => $this->whenLoaded('penghuniAktif', fn () => $k->penghuniAktif
                ->map(fn (PenghuniKamar $p) => $p->user->name)
                ->values()
                ->all()),
        ];
    }
}
