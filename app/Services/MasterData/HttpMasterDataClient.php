<?php

namespace App\Services\MasterData;

use App\Services\MasterData\Data\BangunanMaster;
use App\Services\MasterData\Data\PenggunaMaster;
use App\Services\MasterData\Data\ProfilMaster;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Klien REST API Master Data (Laravel Sanctum, prefix /api/v1).
 *
 * Kontrak yang dipakai (lihat /docs/api di Master Data):
 *   POST auth/login   {login, password, device_name} -> 200 {status, message, data: {token, token_type, user}}
 *                     401 kredensial salah, 403 akun non-aktif
 *   POST auth/logout  (Bearer token pengguna)
 *   GET  users        ?per_page&page -> {data: [UserResource + unit, karyawan, siswa, orang_tua], meta}
 *   GET  users/{id}   -> {data: UserResource + unit, karyawan, siswa, orang_tua}; 404 = tidak ada (login SSO)
 *   GET  bangunan     ?per_page&page -> {data: [BangunanResource + unit], meta}
 *   GET  siswa/{id}   -> {data: SiswaResource + unit, orang_tua}   (detail, tidak disimpan)
 *   GET  karyawan/{id} -> {data: KaryawanResource + unit}          (detail, tidak disimpan)
 */
final class HttpMasterDataClient implements MasterDataClient
{
    /** Pengaman bila meta.last_page tidak wajar. */
    private const MAKS_HALAMAN = 500;

    public function __construct(
        private readonly string $url,
        private readonly ?string $token,
        private readonly int $timeout = 10,
        private readonly int $perHalaman = 100,
        private readonly string $namaPerangkat = 'siboard',
    ) {}

    public function sumber(): string
    {
        return 'http';
    }

    public function login(string $login, string $password): PenggunaMaster
    {
        try {
            $respons = $this->http()->post('auth/login', [
                'login' => $login,
                'password' => $password,
                'device_name' => $this->namaPerangkat,
            ]);
        } catch (ConnectionException $e) {
            throw MasterDataTidakTersedia::koneksi($this->url, $e);
        }

        if (in_array($respons->status(), [401, 422], true)) {
            throw new KredensialDitolak;
        }

        if ($respons->status() === 403) {
            throw new AkunNonaktif;
        }

        if (! $respons->successful()) {
            throw MasterDataTidakTersedia::status($respons->status(), 'auth/login');
        }

        $user = $respons->json('data.user');
        $token = $respons->json('data.token');

        if (is_string($token) && $token !== '') {
            $this->cabutToken($token);
        }

        if (! is_array($user)) {
            throw MasterDataTidakTersedia::formatTidakSesuai('auth/login tanpa data.user');
        }

        return PenggunaMaster::dariApi($user);
    }

    public function pengguna(): array
    {
        return array_map(PenggunaMaster::dariApi(...), $this->semuaHalaman('users'));
    }

    public function akun(int $id): ?PenggunaMaster
    {
        $data = $this->satu("users/{$id}");

        return $data === null ? null : PenggunaMaster::dariApi($data);
    }

    public function bangunan(): array
    {
        return array_map(BangunanMaster::dariApi(...), $this->semuaHalaman('bangunan'));
    }

    public function siswa(int $id): ?ProfilMaster
    {
        $data = $this->satu("siswa/{$id}");

        return $data === null ? null : ProfilMaster::dariSiswa($data);
    }

    public function karyawan(int $id): ?ProfilMaster
    {
        $data = $this->satu("karyawan/{$id}");

        return $data === null ? null : ProfilMaster::dariKaryawan($data);
    }

    /**
     * Data mentah (sudah dipetakan ulang ke bentuk ringkas) untuk ekspor fixture.
     *
     * @return array{pengguna: list<array<string, mixed>>, bangunan: list<array<string, mixed>>}
     */
    public function eksporRingkas(): array
    {
        return [
            'pengguna' => array_map(fn (PenggunaMaster $p) => $p->keApi(), $this->pengguna()),
            'bangunan' => array_map(fn (BangunanMaster $b) => $b->keApi(), $this->bangunan()),
        ];
    }

    /**
     * SiBoard hanya butuh identitas dari login; token pengguna Master Data tidak disimpan supaya
     * tidak bisa dipakai memanggil API data Master Data. Gagal mencabut tidak menggagalkan login.
     */
    private function cabutToken(string $token): void
    {
        try {
            $this->http()->withToken($token)->post('auth/logout');
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @return list<array<mixed>>
     */
    private function semuaHalaman(string $path): array
    {
        if ($this->token === null || $this->token === '') {
            throw MasterDataTidakTersedia::tanpaToken();
        }

        $hasil = [];
        $halaman = 1;

        do {
            $respons = $this->ambil($path, ['per_page' => $this->perHalaman, 'page' => $halaman]);
            $data = $respons->json('data');

            if (! is_array($data)) {
                throw MasterDataTidakTersedia::formatTidakSesuai("{$path} tanpa array data");
            }

            foreach ($data as $baris) {
                if (is_array($baris)) {
                    $hasil[] = $baris;
                }
            }

            $terakhir = $respons->json('meta.last_page');
            $terakhir = is_int($terakhir) ? $terakhir : 1;
            $halaman++;
        } while ($halaman <= $terakhir && $halaman <= self::MAKS_HALAMAN);

        return $hasil;
    }

    /**
     * Satu resource ({data: {...}}); null bila 404.
     *
     * @return array<mixed>|null
     */
    private function satu(string $path): ?array
    {
        if ($this->token === null || $this->token === '') {
            throw MasterDataTidakTersedia::tanpaToken();
        }

        $respons = $this->ambil($path, [], boleh404: true);

        if ($respons->status() === 404) {
            return null;
        }

        $data = $respons->json('data');

        if (! is_array($data)) {
            throw MasterDataTidakTersedia::formatTidakSesuai("{$path} tanpa objek data");
        }

        return $data;
    }

    /**
     * @param  array<string, int|string>  $query
     */
    private function ambil(string $path, array $query, bool $boleh404 = false): Response
    {
        try {
            $respons = $this->http()
                ->withToken((string) $this->token)
                // Ulangi bila koneksi putus; respons 4xx/5xx tidak diulang.
                ->retry(2, 300, fn (Throwable $e) => $e instanceof ConnectionException, throw: false)
                ->get($path, $query);
        } catch (ConnectionException $e) {
            throw MasterDataTidakTersedia::koneksi($this->url, $e);
        }

        if (! $respons->successful() && ! ($boleh404 && $respons->status() === 404)) {
            throw MasterDataTidakTersedia::status($respons->status(), $path);
        }

        return $respons;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->url)
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout)
            ->connectTimeout(min(5, $this->timeout));
    }
}
