<?php

namespace App\Http\Resources;

use App\Enums\KategoriPresensi;
use App\Models\HariLibur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HariLiburResource extends JsonResource
{
    public function __construct(private readonly HariLibur $libur)
    {
        parent::__construct($libur);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $l = $this->libur;
        $hariIni = now()->format('Y-m-d');
        $mulai = $l->mulai->format('Y-m-d');
        $selesai = $l->selesai->format('Y-m-d');

        return [
            'id' => $l->id,
            'mulai' => $mulai,
            'selesai' => $selesai,
            'jumlah_hari' => (int) $l->mulai->diffInDays($l->selesai) + 1,
            'keterangan' => $l->keterangan,
            'kategori' => $l->kategori,
            'kategori_label' => implode(', ', array_map(fn (string $k) => KategoriPresensi::tryFrom($k)?->label() ?? $k, $l->kategori)),
            'keadaan' => match (true) {
                $selesai < $hariIni => 'lewat',
                $mulai <= $hariIni => 'berlangsung',
                default => 'akan_datang',
            },
        ];
    }
}
