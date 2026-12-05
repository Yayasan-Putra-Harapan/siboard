<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatWaktu;
use App\Models\Kunjungan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KunjunganResource extends JsonResource
{
    use FormatWaktu;

    public function __construct(private readonly Kunjungan $kunjungan)
    {
        parent::__construct($kunjungan);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $k = $this->kunjungan;

        return [
            'id' => $k->id,
            'siswa_id' => $k->siswa_id,
            'siswa' => $this->whenLoaded('siswa', fn () => (new SiswaRingkasResource($k->siswa))->resolve()),
            'nama_pengunjung' => $k->nama_pengunjung,
            'hubungan' => $k->hubungan,
            'no_hp' => $k->no_hp,
            'jumlah_orang' => $k->jumlah_orang,
            'jadwal' => $this->waktu($k->jadwal),
            'status' => $k->status->value,
            'status_label' => $k->status->label(),
            'check_in_at' => $this->waktu($k->check_in_at),
            'check_out_at' => $this->waktu($k->check_out_at),
            'catatan' => $k->catatan,
            'dicatat_oleh' => $this->whenLoaded('pencatat', fn () => $k->pencatat->name),
        ];
    }
}
