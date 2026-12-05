<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatWaktu;
use App\Models\CatatanKesehatan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CatatanKesehatanResource extends JsonResource
{
    use FormatWaktu;

    public function __construct(private readonly CatatanKesehatan $catatan)
    {
        parent::__construct($catatan);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $c = $this->catatan;

        return [
            'id' => $c->id,
            'siswa_id' => $c->siswa_id,
            'siswa' => $this->whenLoaded('siswa', fn () => (new SiswaRingkasResource($c->siswa))->resolve()),
            'tanggal' => $this->waktu($c->tanggal),
            'keluhan' => $c->keluhan,
            'suhu' => $c->suhu,
            'tindakan' => $c->tindakan,
            'status' => $c->status->value,
            'status_label' => $c->status->label(),
            'izin_sakit' => $this->whenLoaded('izinSakit', fn () => $c->izinSakit === null ? null : [
                'id' => $c->izinSakit->id,
                'sampai' => $this->waktu($c->izinSakit->rencana_kembali),
                'status' => $c->izinSakit->status->value,
                'status_label' => $c->izinSakit->status->label(),
            ]),
            'dicatat_oleh' => $this->whenLoaded('pencatat', fn () => $c->pencatat->name),
        ];
    }
}
