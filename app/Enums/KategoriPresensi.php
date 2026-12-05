<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/**
 * Kategori presensi pengguna (terpisah dari role/hak akses).
 *
 * Sejak 2026-12-05 SiBoard hanya menangani presensi siswa asrama. Presensi guru & karyawan
 * (datang/pulang) dikelola aplikasi Presensi Pegawai yang terpisah, jadi pegawai tidak punya
 * kategori presensi di SiBoard (users.kategori = NULL). Lihat TA/PLAN-PRESENSI-PEGAWAI.md.
 */
enum KategoriPresensi: string
{
    use PunyaOpsi;

    case Siswa = 'siswa';

    public function label(): string
    {
        return match ($this) {
            self::Siswa => 'Siswa Asrama',
        };
    }
}
