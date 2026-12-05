<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ringkasan siswa yang disisipkan di banyak resource (izin, pelanggaran, kunjungan, ...).
 * `kamar` hanya terisi bila relasi penempatanAktif.kamar.gedung sudah dimuat.
 */
class SiswaRingkasResource extends JsonResource
{
    public function __construct(private readonly User $siswa)
    {
        parent::__construct($siswa);
    }

    /**
     * @return array{id: int, name: string, nomor_induk: string|null, kamar: string|null}
     */
    public function toArray(Request $request): array
    {
        $penempatan = $this->siswa->relationLoaded('penempatanAktif') ? $this->siswa->penempatanAktif : null;

        return [
            'id' => $this->siswa->id,
            'name' => $this->siswa->name,
            'nomor_induk' => $this->siswa->nomor_induk,
            'kamar' => $penempatan === null ? null : "{$penempatan->kamar->gedung->nama} · {$penempatan->kamar->nama}",
        ];
    }
}
