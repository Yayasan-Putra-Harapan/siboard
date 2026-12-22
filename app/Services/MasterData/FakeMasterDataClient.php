<?php

namespace App\Services\MasterData;

use App\Services\MasterData\Data\BangunanMaster;
use App\Services\MasterData\Data\PenggunaMaster;
use App\Services\MasterData\Data\ProfilMaster;
use Illuminate\Support\Str;

/**
 * Master Data tiruan dari file JSON (database/fixtures/master-data), untuk development, demo, dan
 * seeder tanpa server Master Data. Isi file berbentuk sama dengan respons GET /users dan
 * GET /bangunan Master Data ({"data": [...]}), jadi bisa diganti hasil `php artisan master:ekspor-fixture`.
 *
 * Detail siswa diambil dari siswa.json (meniru GET siswa/{id}, berisi orang tua fiktif). Bila tidak
 * ada di sana, detail siswa/pegawai disusun dari pengguna.json.
 *
 * Login: email atau username akun di fixture + kata sandi config('master_data.fake_password').
 * Tidak boleh dipakai di produksi (dicegah di AppServiceProvider).
 */
final class FakeMasterDataClient implements MasterDataClient
{
    public function __construct(
        private readonly string $folder,
        private readonly string $password,
    ) {}

    public function sumber(): string
    {
        return 'fake';
    }

    public function login(string $login, string $password): PenggunaMaster
    {
        $login = Str::lower(trim($login));

        $akun = collect($this->pengguna())->first(
            fn (PenggunaMaster $p) => Str::lower($p->email) === $login || Str::lower((string) $p->username) === $login,
        );

        if ($akun === null || ! hash_equals($this->password, $password)) {
            throw new KredensialDitolak;
        }

        if (! $akun->aktif) {
            throw new AkunNonaktif;
        }

        return $akun;
    }

    public function pengguna(): array
    {
        return array_map(PenggunaMaster::dariApi(...), $this->baca('pengguna.json'));
    }

    public function akun(int $id): ?PenggunaMaster
    {
        $akun = $this->cariAkun(fn (array $u) => ($u['id'] ?? null) === $id);

        return $akun === null ? null : PenggunaMaster::dariApi($akun);
    }

    public function bangunan(): array
    {
        return array_map(BangunanMaster::dariApi(...), $this->baca('bangunan.json'));
    }

    public function siswa(int $id): ?ProfilMaster
    {
        $detail = collect($this->baca('siswa.json', wajib: false))->first(fn (array $s) => ($s['id'] ?? null) === $id);

        if ($detail !== null) {
            return ProfilMaster::dariSiswa($detail);
        }

        $akun = $this->cariAkun(fn (array $u) => ($u['siswa_id'] ?? null) === $id && is_array($u['siswa'] ?? null));

        return $akun === null ? null : ProfilMaster::dariSiswa(['unit' => $akun['unit'] ?? null] + $akun['siswa']);
    }

    public function karyawan(int $id): ?ProfilMaster
    {
        $akun = $this->cariAkun(fn (array $u) => ($u['karyawan_id'] ?? null) === $id && is_array($u['karyawan'] ?? null));

        return $akun === null ? null : ProfilMaster::dariKaryawan(
            ['unit' => $akun['unit'] ?? null, 'email' => $akun['email'] ?? null] + $akun['karyawan'],
        );
    }

    /**
     * @param  callable(array<mixed>): bool  $cocok
     * @return array<mixed>|null
     */
    private function cariAkun(callable $cocok): ?array
    {
        foreach ($this->baca('pengguna.json') as $u) {
            if ($cocok($u)) {
                return $u;
            }
        }

        return null;
    }

    /**
     * @return list<array<mixed>>
     */
    private function baca(string $berkas, bool $wajib = true): array
    {
        $path = rtrim($this->folder, '/\\').DIRECTORY_SEPARATOR.$berkas;

        if (! is_file($path)) {
            if (! $wajib) {
                return [];
            }

            throw new MasterDataTidakTersedia("Fixture Master Data {$berkas} tidak ditemukan di {$this->folder}.");
        }

        $isi = json_decode((string) file_get_contents($path), true);
        $data = is_array($isi) ? ($isi['data'] ?? null) : null;

        if (! is_array($data)) {
            throw MasterDataTidakTersedia::formatTidakSesuai("{$berkas} harus berbentuk {\"data\": [...]}");
        }

        return array_values(array_filter($data, 'is_array'));
    }
}
