<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/**
 * Status akun cermin menurut Master Data. Hanya `aktif` yang boleh masuk SiBoard;
 * users.is_active pada akun Master Data selalu mengikuti status ini.
 */
enum StatusMaster: string
{
    use PunyaOpsi;

    case Aktif = 'aktif';
    // siswa.status di Master Data
    case Lulus = 'lulus';
    case Mutasi = 'mutasi';
    case Keluar = 'keluar';
    // akun/karyawan dinonaktifkan di Master Data
    case Nonaktif = 'nonaktif';
    // siswa/karyawan dihapus, atau akun tidak lagi dikirim Master Data
    case Dihapus = 'dihapus';
    // masih ada di Master Data tetapi bukan cakupan SiBoard (mis. siswa pindah dari unit Boarding)
    case DiLuarCakupan = 'di_luar_cakupan';

    public function label(): string
    {
        return match ($this) {
            self::Aktif => 'Aktif',
            self::Lulus => 'Lulus',
            self::Mutasi => 'Mutasi',
            self::Keluar => 'Keluar',
            self::Nonaktif => 'Nonaktif di Master Data',
            self::Dihapus => 'Dihapus dari Master Data',
            self::DiLuarCakupan => 'Di luar cakupan SiBoard',
        };
    }

    public function aktif(): bool
    {
        return $this === self::Aktif;
    }
}
