<?php

namespace App\Services\MasterData;

use App\Models\User;

/**
 * Detail akun Master Data yang tidak disalin ke cermin (unit, nomor HP, email pegawai, tempat/tanggal
 * lahir, orang tua/wali siswa). Diambil langsung dari API Master Data berdasarkan key cermin setiap
 * kali dibutuhkan, dan tidak disimpan di SiBoard.
 *
 * Kegagalan Master Data tidak menggagalkan halaman: hasilnya berstatus `gagal` dengan pesan.
 */
final class ProfilMasterPengguna
{
    public function __construct(private readonly MasterDataClient $master) {}

    /**
     * @return array{status: 'ada'|'lokal'|'tidak_ditemukan'|'gagal', pesan: string|null, data: array<string, mixed>|null}
     */
    public function untuk(User $user): array
    {
        if (! $user->dariMaster() || ($user->master_siswa_id === null && $user->master_karyawan_id === null)) {
            return ['status' => 'lokal', 'pesan' => null, 'data' => null];
        }

        try {
            $profil = $user->master_siswa_id !== null
                ? $this->master->siswa($user->master_siswa_id)
                : $this->master->karyawan((int) $user->master_karyawan_id);
        } catch (MasterDataTidakTersedia $e) {
            report($e);

            return ['status' => 'gagal', 'pesan' => 'Data dari Master Data tidak bisa dimuat saat ini. Coba lagi nanti.', 'data' => null];
        }

        if ($profil === null) {
            return ['status' => 'tidak_ditemukan', 'pesan' => 'Data ini tidak ditemukan di Master Data.', 'data' => null];
        }

        return ['status' => 'ada', 'pesan' => null, 'data' => $profil->keArray()];
    }
}
