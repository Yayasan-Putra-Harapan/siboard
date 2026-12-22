<?php

namespace Tests\Concerns;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Tiruan API Master Data (base URL test: https://mdm.test/api/v1, lihat phpunit.xml).
 * Bentuk JSON mengikuti UserResource / BangunanResource Master Data.
 */
trait TiruMasterData
{
    private const UNIT = [
        'PG' => 1, 'TK' => 2, 'SD' => 3, 'SMP' => 4, 'SMA' => 5, 'BOARDING' => 6,
    ];

    /** @return array<string, mixed> */
    protected function unitMaster(string $kode): array
    {
        return ['id' => self::UNIT[$kode] ?? 99, 'kode_unit' => $kode, 'nama_unit' => "{$kode} Putra Harapan", 'jenjang' => $kode];
    }

    /**
     * @param  array<string, mixed>  $siswa  timpa field siswa (nisn, nama_lengkap, jenis_kelamin, status, ...)
     * @param  array<string, mixed>  $akun  timpa field akun (is_aktif, email, unit, ...)
     * @return array<string, mixed>
     */
    protected function akunSiswaMaster(int $id, array $siswa = [], array $akun = [], string $unit = 'BOARDING'): array
    {
        $nisn = (string) ($siswa['nisn'] ?? sprintf('00%08d', $id));
        $nama = (string) ($siswa['nama_lengkap'] ?? "Siswa Master {$id}");
        $status = (string) ($siswa['status'] ?? 'aktif');
        $siswaId = (int) ($siswa['id'] ?? $id + 5000);

        return array_replace([
            'id' => $id,
            'name' => $nama,
            'username' => $nisn,
            'email' => "{$nisn}@siswa.putraharapan.my.id",
            'role' => 'siswa',
            'unit_id' => self::UNIT[$unit] ?? 99,
            'unit' => $this->unitMaster($unit),
            'is_aktif' => $status === 'aktif',
            'karyawan_id' => null,
            'karyawan' => null,
            'siswa_id' => $siswaId,
            'siswa' => array_replace([
                'id' => $siswaId, 'nisn' => $nisn, 'nis' => null, 'nama_lengkap' => $nama,
                'jenis_kelamin' => 'L', 'angkatan' => 2025, 'status' => $status,
            ], $siswa),
            'orang_tua_id' => null,
        ], $akun);
    }

    /**
     * @param  array<string, mixed>  $karyawan  timpa field karyawan (role, nip, telepon, is_aktif, ...)
     * @param  array<string, mixed>  $akun
     * @return array<string, mixed>
     */
    protected function akunPegawaiMaster(int $id, array $karyawan = [], array $akun = [], string $unit = 'BOARDING'): array
    {
        $nama = (string) ($karyawan['nama'] ?? "Pegawai Master {$id}");
        $nip = $karyawan['nip'] ?? sprintf('19870315%010d', $id);
        $karyawanId = (int) ($karyawan['id'] ?? $id + 7000);
        $aktif = (bool) ($karyawan['is_aktif'] ?? true);
        $peran = (string) ($karyawan['role'] ?? 'guru');

        return array_replace([
            'id' => $id,
            'name' => $nama,
            'username' => $nip,
            'email' => "pegawai{$id}@putraharapan.sch.id",
            'role' => $peran,
            'unit_id' => self::UNIT[$unit] ?? 99,
            'unit' => $this->unitMaster($unit),
            'is_aktif' => $aktif,
            'karyawan_id' => $karyawanId,
            'karyawan' => array_replace([
                'id' => $karyawanId, 'nip' => $nip, 'nuptk' => null, 'nama' => $nama, 'jenis_kelamin' => 'L',
                'role' => $peran, 'telepon' => '081234567890', 'is_aktif' => $aktif,
            ], $karyawan),
            'siswa_id' => null,
            'siswa' => null,
            'orang_tua_id' => null,
        ], $akun);
    }

    /**
     * Bentuk BangunanResource sejak 2026-12-04: `latitude`, `longitude`, dan `area` (GeoJSON Polygon)
     * menggantikan `koordinat`. Bawaan: bangunan tanpa lokasi.
     *
     * @param  array<string, mixed>  $lokasi  mis. ['area' => $this->areaGeoJson(...)]
     * @return array<string, mixed>
     */
    protected function bangunanMaster(int $id, string $kode, string $unit = 'BOARDING', ?string $nama = null, array $lokasi = []): array
    {
        return array_replace([
            'id' => $id,
            'kode_bangunan' => $kode,
            'nama_bangunan' => $nama ?? "Bangunan {$kode}",
            'unit_id' => self::UNIT[$unit] ?? 99,
            'unit' => $this->unitMaster($unit),
            'jumlah_lantai' => 2,
            'luas' => 500.0,
            'latitude' => null,
            'longitude' => null,
            'area' => null,
            'kondisi' => 'baik',
            'keterangan' => 'Gedung operasional aktif',
        ], $lokasi);
    }

    /**
     * Area persegi seperti dikirim Master Data: GeoJSON Polygon, posisi [lng, lat], ring tertutup.
     *
     * @return array{type: string, coordinates: list<list<array{0: float, 1: float}>>}
     */
    protected function areaGeoJson(float $lat = -7.4245, float $lng = 109.2302, float $setengahSisi = 0.0002): array
    {
        $ring = [
            [$lng - $setengahSisi, $lat - $setengahSisi],
            [$lng + $setengahSisi, $lat - $setengahSisi],
            [$lng + $setengahSisi, $lat + $setengahSisi],
            [$lng - $setengahSisi, $lat + $setengahSisi],
        ];
        $ring[] = $ring[0];

        return ['type' => 'Polygon', 'coordinates' => [$ring]];
    }

    /** @var list<array<string, mixed>> */
    private array $penggunaTiruan = [];

    /** @var list<array<string, mixed>> */
    private array $bangunanTiruan = [];

    private bool $daftarTiruanTerpasang = false;

    /**
     * Tiru GET /users dan GET /bangunan (berpaginasi seperti Laravel paginator). Boleh dipanggil
     * lagi di test yang sama untuk mengganti isi Master Data sebelum sinkronisasi berikutnya.
     *
     * @param  list<array<string, mixed>>  $pengguna
     * @param  list<array<string, mixed>>  $bangunan
     */
    protected function tiruDaftarMaster(array $pengguna = [], array $bangunan = []): void
    {
        $this->penggunaTiruan = $pengguna;
        $this->bangunanTiruan = $bangunan;

        if ($this->daftarTiruanTerpasang) {
            return;
        }

        $this->daftarTiruanTerpasang = true;

        Http::fake([
            'mdm.test/api/v1/users*' => fn (Request $r) => $this->halamanMaster($this->penggunaTiruan, $r),
            'mdm.test/api/v1/bangunan*' => fn (Request $r) => $this->halamanMaster($this->bangunanTiruan, $r),
        ]);
    }

    /**
     * Tiru POST /auth/login & /auth/logout untuk satu akun.
     *
     * @param  array<string, mixed>  $akun
     */
    protected function tiruLoginMaster(array $akun, string $password = 'rahasia-master'): void
    {
        Http::fake([
            'mdm.test/api/v1/auth/login' => function (Request $r) use ($akun, $password) {
                $cocok = in_array($r['login'], [$akun['email'], $akun['username']], true);

                if (! $cocok || $r['password'] !== $password) {
                    return Http::response(['status' => 'error', 'message' => 'Kredensial yang diberikan tidak cocok dengan data kami.'], 401);
                }

                if (! $akun['is_aktif']) {
                    return Http::response(['status' => 'error', 'message' => 'Akun pengguna ini berstatus non-aktif. Silakan hubungi administrator.'], 403);
                }

                return Http::response(['status' => 'success', 'message' => 'Autentikasi berhasil.', 'data' => [
                    'token' => 'sk-yayasan-ph-tokenpenggunauji',
                    'token_type' => 'Bearer',
                    'user' => $akun,
                ]]);
            },
            'mdm.test/api/v1/auth/logout' => Http::response(['status' => 'success', 'message' => 'Berhasil logout.']),
        ]);
    }

    /**
     * Tiru GET /users/{id} (dipakai login SSO) untuk akun-akun berikut; id lain 404.
     *
     * @param  array<string, mixed>  ...$akun
     */
    protected function tiruAkunMaster(array ...$akun): void
    {
        Http::fake([
            'mdm.test/api/v1/users/*' => function (Request $r) use ($akun) {
                $id = (int) basename((string) parse_url($r->url(), PHP_URL_PATH));

                foreach ($akun as $a) {
                    if ($a['id'] === $id) {
                        return Http::response(['data' => $a]);
                    }
                }

                return Http::response(['message' => 'Data tidak ditemukan.'], 404);
            },
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $baris
     */
    private function halamanMaster(array $baris, Request $r): PromiseInterface
    {
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $query);
        $perHalaman = max(1, (int) ($query['per_page'] ?? 15));
        $halaman = max(1, (int) ($query['page'] ?? 1));

        return Http::response([
            'data' => array_slice($baris, ($halaman - 1) * $perHalaman, $perHalaman),
            'meta' => [
                'current_page' => $halaman,
                'last_page' => max(1, (int) ceil(count($baris) / $perHalaman)),
                'per_page' => $perHalaman,
                'total' => count($baris),
            ],
        ]);
    }
}
