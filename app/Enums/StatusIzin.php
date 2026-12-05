<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/**
 * Alur izin:
 *   diajukan ─┬─▶ disetujui ──▶ keluar ──▶ kembali
 *             ├─▶ ditolak            ╲
 *             └─▶ dibatalkan          ╲ (izin sakit: disetujui ──▶ kembali, tanpa "keluar")
 */
enum StatusIzin: string
{
    use PunyaOpsi;

    case Diajukan = 'diajukan';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';
    case Dibatalkan = 'dibatalkan';
    case Keluar = 'keluar';
    case Kembali = 'kembali';

    public function label(): string
    {
        return match ($this) {
            self::Diajukan => 'Diajukan',
            self::Disetujui => 'Disetujui',
            self::Ditolak => 'Ditolak',
            self::Dibatalkan => 'Dibatalkan',
            self::Keluar => 'Sedang Keluar',
            self::Kembali => 'Sudah Kembali',
        };
    }

    /** Izin yang masih "hidup" (dipakai untuk mencegah izin ganda & rekap presensi). */
    public function aktif(): bool
    {
        return in_array($this, [self::Disetujui, self::Keluar], true);
    }

    /** @return list<string> */
    public static function nilaiAktif(): array
    {
        return [self::Disetujui->value, self::Keluar->value];
    }
}
