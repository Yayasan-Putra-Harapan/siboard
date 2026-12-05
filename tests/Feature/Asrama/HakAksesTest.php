<?php

namespace Tests\Feature\Asrama;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuatDataAsrama;
use Tests\TestCase;

class HakAksesTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase;

    /**
     * Matriks hak akses endpoint (Bagian 2.2 plan implementasi).
     *
     * @return array<string, array{string, list<string>}>
     */
    public static function endpoint(): array
    {
        $semua = ['admin', 'pengelola', 'musyrif', 'guru', 'karyawan', 'siswa'];
        $petugas = ['admin', 'pengelola', 'musyrif'];
        $kelola = ['admin', 'pengelola'];
        // Punya kategori presensi bawaan (admin & pengelola tidak).
        // Presensi di SiBoard khusus siswa; guru & karyawan presensi di aplikasi Presensi Pegawai.
        $berkategori = ['siswa'];

        return [
            'dasbor' => ['/api/v1/dasbor', $semua],
            'referensi' => ['/api/v1/referensi', $semua],
            'pengguna' => ['/api/v1/pengguna', ['admin']],
            'sinkronisasi master data' => ['/api/v1/sinkronisasi', ['admin']],
            'gedung' => ['/api/v1/gedung', $kelola],
            'kategori pelanggaran' => ['/api/v1/kategori-pelanggaran', $kelola],
            'pengumuman (kelola)' => ['/api/v1/pengumuman', $kelola],
            'sesi presensi' => ['/api/v1/presensi/sesi', $kelola],
            'opsi gedung presensi' => ['/api/v1/opsi/gedung-presensi', $kelola],
            'pantau presensi' => ['/api/v1/presensi/pantau', $petugas],
            'rekap presensi' => ['/api/v1/presensi/rekap', $petugas],
            'hari libur' => ['/api/v1/presensi/hari-libur', $kelola],
            'presensi hari ini' => ['/api/v1/presensi/hari-ini', $berkategori],
            'riwayat presensi' => ['/api/v1/presensi/riwayat', $berkategori],
            'opsi musyrif' => ['/api/v1/opsi/musyrif', $kelola],
            'kamar' => ['/api/v1/kamar', $petugas],
            'monitoring siswa' => ['/api/v1/siswa', $petugas],
            'pelanggaran' => ['/api/v1/pelanggaran', $petugas],
            'poin tertinggi' => ['/api/v1/pelanggaran/poin-tertinggi', $petugas],
            'kunjungan' => ['/api/v1/kunjungan', $petugas],
            'kesehatan' => ['/api/v1/kesehatan', $petugas],
            'opsi siswa' => ['/api/v1/opsi/siswa', $petugas],
            'izin' => ['/api/v1/izin', [...$petugas, 'siswa']],
        ];
    }

    /**
     * @param  list<string>  $boleh
     */
    #[DataProvider('endpoint')]
    public function test_endpoint_hanya_terbuka_untuk_peran_yang_berhak(string $url, array $boleh): void
    {
        foreach (Role::cases() as $role) {
            $respons = $this->masukSebagai(User::factory()->role($role)->create())->getJson($url);

            in_array($role->value, $boleh, true)
                ? $respons->assertOk()
                : $respons->assertForbidden();
        }
    }

    public function test_musyrif_hanya_melihat_siswa_di_gedung_binaannya(): void
    {
        $gedungA = $this->gedungAsrama('L');
        $gedungB = $this->gedungAsrama('L');
        $musyrif = $this->musyrifUntuk($gedungA);
        $binaan = $this->siswaDi($gedungA);
        $lain = $this->siswaDi($gedungB);

        $this->masukSebagai($musyrif)->getJson('/api/v1/siswa')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $binaan->id);

        $this->getJson("/api/v1/siswa/{$binaan->id}")->assertOk();
        $this->getJson("/api/v1/siswa/{$lain->id}")->assertForbidden();
        $this->getJson('/api/v1/opsi/siswa')->assertJsonCount(1, 'data');
    }

    public function test_siswa_hanya_bisa_membuka_profilnya_sendiri(): void
    {
        $gedung = $this->gedungAsrama();
        $siswa = $this->siswaDi($gedung);
        $temannya = $this->siswaDi($gedung);

        $this->masukSebagai($siswa)->getJson("/api/v1/siswa/{$siswa->id}")
            ->assertOk()
            ->assertJsonPath('data.dilihat_siswa_sendiri', true);
        $this->getJson("/api/v1/siswa/{$temannya->id}")->assertForbidden();
    }

    public function test_hak_akses_dikirim_ke_klien(): void
    {
        $this->masukSebagai(User::factory()->musyrif()->create())->getJson('/api/v1/auth/me')
            ->assertJsonPath('data.can', [
                'kelolaPengguna' => false,
                'kelolaAsrama' => false,
                'petugasAsrama' => true,
                'presensi' => false,
                'siswa' => false,
            ]);
    }

    public function test_respons_error_selalu_json(): void
    {
        $this->masukSebagai(User::factory()->admin()->create());

        $this->getJson('/api/v1/pengguna/999999')->assertNotFound()->assertJsonStructure(['message']);
        $this->postJson('/api/v1/pengguna', [])->assertUnprocessable()->assertJsonStructure(['message', 'errors']);
    }
}
