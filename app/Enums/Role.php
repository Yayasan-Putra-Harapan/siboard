<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/**
 * Peran = hak akses menu. Kategori presensi disimpan terpisah di users.kategori dan hanya terisi
 * untuk siswa (presensi pegawai ada di aplikasi Presensi Pegawai).
 */
enum Role: string
{
    use PunyaOpsi;

    case Admin = 'admin';
    case Pengelola = 'pengelola';
    case Musyrif = 'musyrif';
    case Guru = 'guru';
    case Karyawan = 'karyawan';
    case Siswa = 'siswa';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin Yayasan',
            self::Pengelola => 'Pengelola Asrama',
            self::Musyrif => 'Musyrif / Wali Asrama',
            self::Guru => 'Guru',
            self::Karyawan => 'Karyawan',
            self::Siswa => 'Siswa Asrama',
        };
    }

    /**
     * Kategori presensi untuk peran ini. Hanya siswa yang presensi di SiBoard; guru, karyawan,
     * musyrif, dan pengelola presensi di aplikasi Presensi Pegawai.
     */
    public function kategoriBawaan(): ?KategoriPresensi
    {
        return $this === self::Siswa ? KategoriPresensi::Siswa : null;
    }

    /** Admin & pengelola melihat seluruh siswa; musyrif hanya siswa di gedung binaannya. */
    public function lihatSemuaSiswa(): bool
    {
        return in_array($this, [self::Admin, self::Pengelola], true);
    }

    /** Peran yang mengurus operasional asrama harian. */
    public function petugasAsrama(): bool
    {
        return in_array($this, [self::Admin, self::Pengelola, self::Musyrif], true);
    }
}
