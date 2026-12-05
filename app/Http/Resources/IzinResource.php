<?php

namespace App\Http\Resources;

use App\Enums\StatusIzin;
use App\Http\Resources\Concerns\FormatWaktu;
use App\Models\Izin;
use App\Models\User;
use App\Services\Asrama\AlurIzin;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IzinResource extends JsonResource
{
    use FormatWaktu;

    public function __construct(private readonly Izin $izin)
    {
        parent::__construct($izin);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $i = $this->izin;
        $user = $request->user();

        return [
            'id' => $i->id,
            'siswa' => (new SiswaRingkasResource($i->siswa))->resolve(),
            'jenis' => $i->jenis->value,
            'jenis_label' => $i->jenis->label(),
            'alasan' => $i->alasan,
            'tujuan' => $i->tujuan,
            'penjemput' => $i->penjemput,
            // Foto hanya bisa diambil lewat route ini (sesi / token); null = izin lama tanpa bukti.
            'bukti_url' => $i->bukti_path === null ? null : route(
                $request->is('api/*') ? 'api.v1.izin.bukti' : 'izin.bukti',
                ['izin' => $i->id, 'v' => substr(md5($i->bukti_path), 0, 8)],
                false,
            ),
            // Boleh diubah selama masih menunggu (daftar sudah dibatasi ke izin yang boleh dilihat).
            'bisa_ubah' => $i->status === StatusIzin::Diajukan,
            'mulai' => $this->waktu($i->mulai),
            'rencana_kembali' => $this->waktu($i->rencana_kembali),
            'status' => $i->status->value,
            'status_label' => $i->status->label(),
            'terlambat' => $i->terlambatKembali(),
            'keluar_at' => $this->waktu($i->keluar_at),
            'kembali_at' => $this->waktu($i->kembali_at),
            'catatan_petugas' => $i->catatan_petugas,
            'diajukan_oleh' => $this->whenLoaded('pengaju', fn () => $i->pengaju->name),
            'diproses_oleh' => $this->whenLoaded('pemroses', fn () => $i->pemroses?->name),
            // Aksi yang boleh dilakukan pengguna yang sedang login (setujui, tolak, batalkan, keluar, kembali).
            'aksi' => $user instanceof User ? app(AlurIzin::class)->aksiTersedia($i, $user) : [],
        ];
    }
}
