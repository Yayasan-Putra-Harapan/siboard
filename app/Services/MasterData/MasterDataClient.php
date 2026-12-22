<?php

namespace App\Services\MasterData;

use App\Services\MasterData\Data\BangunanMaster;
use App\Services\MasterData\Data\PenggunaMaster;
use App\Services\MasterData\Data\ProfilMaster;

/**
 * Satu-satunya pintu SiBoard ke Master Data. Kode lain tidak boleh memanggil API Master Data
 * langsung, sehingga perubahan kontrak cukup ditangani di implementasi kelas ini.
 *
 * Implementasi: HttpMasterDataClient (server sungguhan) dan FakeMasterDataClient (fixture JSON).
 */
interface MasterDataClient
{
    /** 'http' atau 'fake', dicatat di riwayat sinkronisasi. */
    public function sumber(): string;

    /**
     * Periksa kredensial lewat POST /auth/login Master Data dan kembalikan akunnya.
     * Token Master Data yang diterbitkan langsung dicabut; SiBoard menerbitkan tokennya sendiri.
     *
     * @throws KredensialDitolak
     * @throws AkunNonaktif
     * @throws MasterDataTidakTersedia
     */
    public function login(string $login, string $password): PenggunaMaster;

    /**
     * Semua akun di Master Data (seluruh halaman GET /users).
     *
     * @return list<PenggunaMaster>
     *
     * @throws MasterDataTidakTersedia
     */
    public function pengguna(): array;

    /**
     * Satu akun (GET /users/{id}, relasi sama dengan respons login). Dipakai login lewat SSO: id_token
     * hanya membawa users.id Master Data, sisanya diambil dari sini. Null bila akun tidak ada (404).
     *
     * @throws MasterDataTidakTersedia
     */
    public function akun(int $id): ?PenggunaMaster;

    /**
     * Semua bangunan di Master Data (seluruh halaman GET /bangunan).
     *
     * @return list<BangunanMaster>
     *
     * @throws MasterDataTidakTersedia
     */
    public function bangunan(): array;

    /**
     * Detail satu siswa (GET siswa/{id}, termasuk unit & orang tua) untuk ditampilkan.
     * Null bila siswa tidak ada (404). Hasilnya tidak disimpan di SiBoard.
     *
     * @throws MasterDataTidakTersedia
     */
    public function siswa(int $id): ?ProfilMaster;

    /**
     * Detail satu pegawai (GET karyawan/{id}, termasuk unit) untuk ditampilkan.
     * Null bila pegawai tidak ada (404). Hasilnya tidak disimpan di SiBoard.
     *
     * @throws MasterDataTidakTersedia
     */
    public function karyawan(int $id): ?ProfilMaster;
}
