<?php

namespace App\Http\Resources;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Akun yang sedang login, termasuk hak akses (`can`) agar klien bisa menyesuaikan menu.
 */
class AkunResource extends JsonResource
{
    public function __construct(private readonly User $user)
    {
        parent::__construct($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $u = $this->user;

        return [
            'id' => $u->id,
            'name' => $u->name,
            // Email & nomor HP hanya untuk akun lokal; akun Master Data: lihat ProfilMasterPengguna.
            'email' => $u->email,
            'role' => $u->role->value,
            'role_label' => $u->role->label(),
            'kategori' => $u->kategori?->value,
            'kategori_label' => $u->kategori?->label(),
            'nomor_induk' => $u->nomor_induk,
            'jenis_kelamin' => $u->jenis_kelamin,
            'no_hp' => $u->no_hp,
            // master = akun Master Data (identitas & kata sandi dikelola di sana), lokal = akun SiBoard.
            'sumber' => $u->dariMaster() ? 'master' : 'lokal',
            'terkunci' => $u->kolomTerkunci(),
            'can' => [
                'kelolaPengguna' => $u->can('kelola-pengguna'),
                'kelolaAsrama' => $u->can('kelola-asrama'),
                'petugasAsrama' => $u->can('petugas-asrama'),
                'presensi' => $u->can('presensi-mandiri'),
                'siswa' => $u->punyaRole(Role::Siswa),
            ],
        ];
    }
}
