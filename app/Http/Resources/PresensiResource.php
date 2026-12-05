<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatWaktu;
use App\Models\Presensi;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PresensiResource extends JsonResource
{
    use FormatWaktu;

    public function __construct(private readonly Presensi $presensi)
    {
        parent::__construct($presensi);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $p = $this->presensi;

        return [
            'id' => $p->id,
            'sesi' => $this->whenLoaded('sesi', fn () => ['id' => $p->sesi->id, 'nama' => $p->sesi->nama]),
            'gedung' => $this->whenLoaded('gedung', fn () => $p->gedung === null ? null : ['id' => $p->gedung->id, 'nama' => $p->gedung->nama]),
            'tanggal' => $this->tanggal($p->tanggal),
            'waktu' => $this->waktu($p->waktu),
            'waktu_perangkat' => $this->waktu($p->waktu_perangkat),
            'latitude' => $p->latitude,
            'longitude' => $p->longitude,
            'akurasi' => $p->akurasi,
            'status' => $p->status->value,
            'status_label' => $p->status->label(),
        ];
    }
}
