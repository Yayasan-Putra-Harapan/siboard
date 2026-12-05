<?php

namespace App\Http\Resources;

use App\Models\Gedung;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GedungResource extends JsonResource
{
    public function __construct(private readonly Gedung $gedung)
    {
        parent::__construct($gedung);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $g = $this->gedung;

        return [
            'id' => $g->id,
            'kode' => $g->kode,
            'nama' => $g->nama,
            'jenis' => $g->jenis->value,
            'jenis_label' => $g->jenis->label(),
            'peruntukan' => $g->peruntukan,
            'keterangan' => $g->keterangan,
            'is_active' => $g->is_active,
            // Master Data: kode & nama mengikuti bangunan di Master Data.
            'sumber' => $g->dariMaster() ? 'master' : 'lokal',
            'master_bangunan_id' => $g->master_bangunan_id,
            'synced_at' => $g->synced_at?->toIso8601String(),
            'terkunci' => $g->kolomTerkunci(),
            // true = poligon mengikuti bangunan.area di Master Data dan tidak bisa diubah di SiBoard.
            'area_dari_master' => $g->areaTerkunci(),
            'master_area_url' => $g->dariMaster()
                ? rtrim((string) config('master_data.web_url'), '/')."/bangunan/{$g->master_bangunan_id}/area"
                : null,
            // [[lat, lng], ...] urutan Leaflet, tanpa titik penutup.
            'poligon' => $g->poligon ?? [],
            'jumlah_titik' => count($g->poligon ?? []),
            'kamar_count' => $this->whenCounted('kamar'),
            'penghuni_count' => $this->whenCounted('penghuniAktif'),
            'kapasitas' => $this->whenAggregated('kamar', 'kapasitas', 'sum', fn ($nilai) => (int) $nilai),
            'musyrif' => $this->whenLoaded('musyrif', fn () => $g->musyrif
                ->map(fn (User $m) => ['id' => $m->id, 'name' => $m->name])
                ->values()
                ->all()),
        ];
    }
}
