<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatWaktu;
use App\Models\Pelanggaran;
use App\Models\Pembinaan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PelanggaranResource extends JsonResource
{
    use FormatWaktu;

    public function __construct(private readonly Pelanggaran $pelanggaran)
    {
        parent::__construct($pelanggaran);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $p = $this->pelanggaran;

        return [
            'id' => $p->id,
            'siswa' => $this->whenLoaded('siswa', fn () => (new SiswaRingkasResource($p->siswa))->resolve()),
            'kategori' => $p->kategori->nama,
            'tingkat' => $p->kategori->tingkat->value,
            'tingkat_label' => $p->kategori->tingkat->label(),
            'tanggal' => $this->tanggal($p->tanggal),
            'poin' => $p->poin,
            'deskripsi' => $p->deskripsi,
            'status_pembinaan' => $p->status_pembinaan->value,
            'status_pembinaan_label' => $p->status_pembinaan->label(),
            'dicatat_oleh' => $this->whenLoaded('pencatat', fn () => $p->pencatat->name),
            'pembinaan' => $this->whenLoaded('pembinaan', fn () => $p->pembinaan
                ->map(fn (Pembinaan $b) => [
                    'id' => $b->id,
                    'tanggal' => $this->tanggal($b->tanggal),
                    'tindakan' => $b->tindakan,
                    'catatan' => $b->catatan,
                    'ditangani_oleh' => $b->penangan->name,
                ])
                ->values()
                ->all()),
        ];
    }
}
