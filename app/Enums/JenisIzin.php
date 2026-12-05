<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/** Jenis izin siswa asrama. */
enum JenisIzin: string
{
    use PunyaOpsi;

    case Keluar = 'keluar';
    case Pulang = 'pulang';
    case Sakit = 'sakit';
    /** Kegiatan resmi (lomba, study tour); dibuat massal oleh petugas, langsung disetujui. */
    case Dispensasi = 'dispensasi';

    public function label(): string
    {
        return match ($this) {
            self::Keluar => 'Izin Keluar',
            self::Pulang => 'Izin Pulang',
            self::Sakit => 'Izin Sakit',
            self::Dispensasi => 'Dispensasi',
        };
    }

    /** Tanpa tahap "keluar": berlaku sejak mulai (sakit, dispensasi). */
    public function tanpaKeluar(): bool
    {
        return in_array($this, [self::Sakit, self::Dispensasi], true);
    }

    /**
     * Jenis yang bisa dipilih saat mengajukan/mencatat izin biasa (dispensasi lewat form massal).
     *
     * @return list<self>
     */
    public static function untukPengajuan(): array
    {
        return [self::Keluar, self::Pulang, self::Sakit];
    }
}
