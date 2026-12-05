<?php

namespace App\Http\Resources;

use App\Enums\KategoriPresensi;
use App\Models\Gedung;
use App\Models\SesiPresensi;
use App\Support\Hari;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SesiPresensiResource extends JsonResource
{
    public function __construct(private readonly SesiPresensi $sesi)
    {
        parent::__construct($sesi);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $s = $this->sesi;
        $sekarang = now();
        $hariIni = $s->berlakuPada($sekarang) ? $s->keadaan($sekarang) : null;

        return [
            'id' => $s->id,
            'nama' => $s->nama,
            'kategori' => $s->kategori,
            'kategori_label' => implode(', ', array_map(
                fn (string $k) => KategoriPresensi::tryFrom($k)?->label() ?? $k,
                $s->kategori,
            )),
            'peruntukan' => $s->peruntukan,
            'peruntukan_label' => match ($s->peruntukan) {
                'L' => 'Putra',
                'P' => 'Putri',
                default => null,
            },
            'hari' => Hari::normalisasi($s->hari),
            'hari_label' => $s->labelHari(),
            'jam_mulai' => SesiPresensi::jamPendek($s->jam_mulai),
            'jam_selesai' => SesiPresensi::jamPendek($s->jam_selesai),
            'batas_tepat_waktu' => SesiPresensi::jamPendek($s->batas_tepat_waktu),
            'keterangan' => $s->keterangan,
            'is_active' => $s->is_active,
            'gedung' => $this->whenLoaded('gedung', fn () => $s->gedung->map(fn (Gedung $g) => [
                'id' => $g->id,
                'kode' => $g->kode,
                'nama' => $g->nama,
                'punya_area' => $g->punyaArea(),
                'is_active' => $g->is_active,
            ])->values()->all()),
            // Keadaan saat ini bila sesi berlaku hari ini; null = tidak ada jadwal hari ini.
            'hari_ini' => $hariIni?->value,
            'hari_ini_label' => $hariIni?->label(),
            'created_at' => $s->created_at?->toIso8601String(),
            'updated_at' => $s->updated_at?->toIso8601String(),
        ];
    }
}
