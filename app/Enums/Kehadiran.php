<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/**
 * Status kehadiran satu orang pada satu sesi di satu tanggal (PLAN 4.14 b).
 * Yang disimpan di tabel `presensi` hanya TepatWaktu / Terlambat / Hadir; sisanya dihitung.
 */
enum Kehadiran: string
{
    use PunyaOpsi;

    case TepatWaktu = 'tepat_waktu';
    case Terlambat = 'terlambat';
    case Hadir = 'hadir';
    case Izin = 'izin';
    case Sakit = 'sakit';
    case Alpa = 'alpa';
    case Belum = 'belum';

    public function label(): string
    {
        return match ($this) {
            self::TepatWaktu => 'Tepat waktu',
            self::Terlambat => 'Terlambat',
            self::Hadir => 'Hadir',
            self::Izin => 'Izin',
            self::Sakit => 'Sakit',
            self::Alpa => 'Alpa',
            self::Belum => 'Belum presensi',
        };
    }

    /** Berasal dari presensi GPS (dihitung hadir). */
    public function hadir(): bool
    {
        return in_array($this, [self::TepatWaktu, self::Terlambat, self::Hadir], true);
    }

    /** Berhalangan yang dimaafkan (tidak menurunkan persentase). */
    public function berhalangan(): bool
    {
        return in_array($this, [self::Izin, self::Sakit], true);
    }
}
