<?php

namespace App\Services\MasterData;

use App\Enums\Role;
use App\Enums\StatusMaster;
use App\Services\MasterData\Data\KaryawanMaster;
use App\Services\MasterData\Data\PenggunaMaster;

/**
 * Aturan menerjemahkan akun Master Data menjadi akun cermin SiBoard:
 *  - siapa yang masuk cakupan SiBoard (siswa unit Boarding, guru & karyawan),
 *  - peran & kategori presensi awal,
 *  - status aktif,
 *  - kolom identitas yang disalin (hanya yang dipakai untuk mencari, memfilter, dan mengurutkan).
 */
final class PemetaanPengguna
{
    public function masukCakupan(PenggunaMaster $p): bool
    {
        return match ($p->jenis()) {
            'siswa' => self::unitCocok($p->unitKode, 'unit_siswa'),
            'karyawan' => self::unitCocok($p->unitKode, 'unit_karyawan'),
            // superadmin/operator (backoffice Master Data) dan orang tua tidak memakai SiBoard.
            default => false,
        };
    }

    public function status(PenggunaMaster $p): StatusMaster
    {
        return match ($p->jenis()) {
            'siswa' => match (true) {
                $p->siswa === null => StatusMaster::Dihapus,
                $p->siswa->status !== StatusMaster::Aktif->value => StatusMaster::tryFrom($p->siswa->status) ?? StatusMaster::Nonaktif,
                ! $p->aktif => StatusMaster::Nonaktif,
                default => StatusMaster::Aktif,
            },
            'karyawan' => match (true) {
                $p->karyawan === null => StatusMaster::Dihapus,
                ! $p->karyawan->aktif, ! $p->aktif => StatusMaster::Nonaktif,
                default => StatusMaster::Aktif,
            },
            default => $p->aktif ? StatusMaster::DiLuarCakupan : StatusMaster::Nonaktif,
        };
    }

    /**
     * Peran yang mengikuti Master Data: siswa; musyrif bila salah satu peran pegawainya musyrif
     * (didahulukan karena memberi akses asrama); guru bila salah satu perannya guru; selain itu
     * karyawan (pustakawan, staf, kepala sekolah, ...). Pengelola & admin adalah hak akses khusus
     * SiBoard: diberikan admin dan tidak pernah ditimpa sinkronisasi.
     */
    public function peranBawaan(PenggunaMaster $p): Role
    {
        $peran = $p->karyawan !== null ? $p->karyawan->peranDaftar : [$p->role];

        return match (true) {
            $p->jenis() === 'siswa' => Role::Siswa,
            in_array(KaryawanMaster::PERAN_MUSYRIF, $peran, true) => Role::Musyrif,
            in_array(KaryawanMaster::PERAN_GURU, $peran, true) => Role::Guru,
            default => Role::Karyawan,
        };
    }

    /** Peran SiBoard yang selalu mengikuti Master Data (bukan pengelola/admin). */
    public static function peranTurunanMaster(Role $peran): bool
    {
        return in_array($peran, [Role::Siswa, Role::Guru, Role::Karyawan, Role::Musyrif], true);
    }

    /**
     * Kolom cermin. Email, username, unit, dan nomor HP sengaja tidak disalin (hanya untuk tampilan,
     * diambil dari API saat dibutuhkan); email & nomor HP dikosongkan supaya akun lokal yang ditautkan
     * tidak menyimpan salinan lama. Field yang tidak dikirim (mis. siswa sudah dihapus) tidak ditulis
     * agar nilai terakhir tetap tersimpan.
     *
     * @return array<string, mixed>
     */
    public function atribut(PenggunaMaster $p): array
    {
        $atribut = [
            'master_user_id' => $p->id,
            'master_siswa_id' => $p->siswaId,
            'master_karyawan_id' => $p->karyawanId,
            'name' => $p->nama,
            'email' => null,
            'no_hp' => null,
            // Dipakai logika peran (bukan tampilan), jadi ikut disalin.
            'peran_master' => $this->peranBawaan($p),
        ];

        if ($p->siswa !== null) {
            $atribut['nomor_induk'] = $p->siswa->nisn;
            $atribut['jenis_kelamin'] = $p->siswa->jenisKelamin;
        }

        if ($p->karyawan !== null) {
            $atribut['nomor_induk'] = $p->karyawan->nomorInduk();
            $atribut['jenis_kelamin'] = $p->karyawan->jenisKelamin;
        }

        return $atribut;
    }

    /** Kosong di config = semua unit. */
    public static function unitCocok(?string $kodeUnit, string $kunciCakupan): bool
    {
        $daftar = config("master_data.cakupan.{$kunciCakupan}", []);
        $daftar = is_array($daftar) ? $daftar : [];

        return $daftar === [] || ($kodeUnit !== null && in_array(strtoupper($kodeUnit), $daftar, true));
    }
}
