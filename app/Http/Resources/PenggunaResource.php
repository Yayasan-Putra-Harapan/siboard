<?php

namespace App\Http\Resources;

use App\Enums\Role;
use App\Http\Resources\Concerns\FormatWaktu;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PenggunaResource extends JsonResource
{
    use FormatWaktu;

    public function __construct(private readonly User $pengguna)
    {
        parent::__construct($pengguna);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $u = $this->pengguna;
        $penempatan = $u->relationLoaded('penempatanAktif') ? $u->penempatanAktif : null;

        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $u->role->value,
            'role_label' => $u->role->label(),
            'kategori' => $u->kategori?->value,
            'kategori_label' => $u->kategori?->label(),
            'nomor_induk' => $u->nomor_induk,
            'jenis_kelamin' => $u->jenis_kelamin,
            'no_hp' => $u->no_hp,
            'is_active' => $u->is_active,
            'kamar' => $penempatan === null ? null : "{$penempatan->kamar->gedung->nama} · {$penempatan->kamar->nama}",
            // Master Data
            'sumber' => $u->dariMaster() ? 'master' : 'lokal',
            'master_user_id' => $u->master_user_id,
            'jenis_master' => match (true) {
                $u->master_siswa_id !== null => 'siswa',
                $u->master_karyawan_id !== null => 'karyawan',
                default => null,
            },
            // Peran menurut Master Data (guru/karyawan/musyrif/siswa); pengelola & admin diatur SiBoard.
            'peran_master' => $u->peran_master?->value,
            'peran_master_label' => $u->peran_master?->label(),
            'status_master' => $u->status_master?->value,
            'status_master_label' => $u->status_master?->label(),
            'synced_at' => $this->waktu($u->synced_at),
            // Kolom yang dikunci di formulir (dikelola Master Data) dan peran yang boleh dipilih.
            'terkunci' => $u->kolomTerkunci(),
            'peran_boleh' => array_map(fn (Role $r) => $r->value, $u->peranYangBoleh()),
        ];
    }
}
