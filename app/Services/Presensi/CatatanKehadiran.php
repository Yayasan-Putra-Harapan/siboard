<?php

namespace App\Services\Presensi;

use App\Enums\Kehadiran;
use App\Models\Izin;
use App\Models\KoreksiKehadiran;
use App\Models\Presensi;
use App\Models\SesiPresensi;

/**
 * Hasil StatusKehadiran untuk satu (pengguna, sesi, tanggal).
 *
 * `koreksi` terisi bila status berasal dari koreksi manual petugas (penanda "manual").
 * `izin` berisi izin yang memaafkan (status Izin/Sakit), atau pengajuan yang masih menunggu
 * persetujuan bila `menungguIzin` true.
 */
final readonly class CatatanKehadiran
{
    public function __construct(
        public string $tanggal,
        public SesiPresensi $sesi,
        public Kehadiran $status,
        public ?Presensi $presensi = null,
        public ?Izin $izin = null,
        public bool $menungguIzin = false,
        public ?KoreksiKehadiran $koreksi = null,
        public int $userId = 0,
    ) {}
}
