<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatWaktu;
use App\Models\PenghuniKamar;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PenghuniKamarResource extends JsonResource
{
    use FormatWaktu;

    public function __construct(private readonly PenghuniKamar $penghuni)
    {
        parent::__construct($penghuni);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $p = $this->penghuni;

        return [
            'id' => $p->id,
            'kamar_id' => $p->kamar_id,
            'siswa' => $this->whenLoaded('user', fn () => [
                'id' => $p->user->id,
                'name' => $p->user->name,
                'nomor_induk' => $p->user->nomor_induk,
            ]),
            'kamar' => $this->whenLoaded('kamar', fn () => $p->kamar->relationLoaded('gedung')
                ? "{$p->kamar->gedung->nama} · {$p->kamar->nama}"
                : $p->kamar->nama),
            'no_kasur' => $p->no_kasur,
            'tanggal_masuk' => $this->tanggal($p->tanggal_masuk),
            'tanggal_keluar' => $this->tanggal($p->tanggal_keluar),
            'alasan_keluar' => $p->alasan_keluar,
        ];
    }
}
