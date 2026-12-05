<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatWaktu;
use App\Models\Pengumuman;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PengumumanResource extends JsonResource
{
    use FormatWaktu;

    public function __construct(private readonly Pengumuman $pengumuman)
    {
        parent::__construct($pengumuman);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $p = $this->pengumuman;

        return [
            'id' => $p->id,
            'judul' => $p->judul,
            'isi' => $p->isi,
            'target_role' => $p->target_role ?? [],
            'disematkan' => $p->disematkan,
            'terbit_at' => $this->waktu($p->terbit_at),
            'penulis' => $this->whenLoaded('penulis', fn () => $p->penulis->name),
        ];
    }
}
