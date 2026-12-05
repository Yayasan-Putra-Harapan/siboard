<?php

namespace Tests\Feature\MasterData;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Services\MasterData\FakeMasterDataClient;
use App\Services\MasterData\MasterDataClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuatDataAsrama;
use Tests\TestCase;

/**
 * Detail yang tidak disalin ke cermin diambil dari API Master Data saat dibutuhkan (berdasarkan key).
 */
class ProfilMasterTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase;

    /** @return array<string, mixed> SiswaResource Master Data lengkap, termasuk field sensitif. */
    private function siswaResource(int $id): array
    {
        return [
            'id' => $id, 'nisn' => '0091234501', 'nis' => '2026001', 'nik' => '3374010101100001',
            'nama_lengkap' => 'Muhammad Rizki', 'jenis_kelamin' => 'L', 'tempat_lahir' => 'Semarang',
            'tanggal_lahir' => '2010-01-01', 'agama' => 'Islam', 'unit_id' => 6,
            'unit' => ['id' => 6, 'kode_unit' => 'BOARDING', 'nama_unit' => 'Boarding School Putra Harapan'],
            'orang_tua_id' => 9, 'no_hp' => '085700001111', 'alamat' => 'Jl. Rahasia 1', 'angkatan' => 2024,
            'status' => 'aktif', 'foto_url' => null,
            'orang_tua' => [
                'id' => 9, 'no_kk' => '3374010101100009', 'nik_ayah' => '3374010101700001', 'nama_ayah' => 'Slamet Riyadi',
                'penghasilan_ayah' => '5000000', 'nama_ibu' => 'Sri Wahyuni', 'nama_wali' => null, 'hubungan_wali' => null,
                'telepon' => '081230000001', 'alamat' => 'Jl. Rahasia 1',
            ],
        ];
    }

    /** @return array{0: User, 1: User} [musyrif, siswa Master Data di gedung binaannya] */
    private function siswaBinaan(): array
    {
        $gedung = $this->gedungAsrama('L');
        $siswa = User::factory()->siswa('L')->dariMaster(100)->create();
        $this->tempatkan($siswa, $this->kamarDi($gedung));

        return [$this->musyrifUntuk($gedung), $siswa];
    }

    public function test_profil_siswa_api_memuat_detail_dari_master_data_tanpa_field_sensitif(): void
    {
        [$musyrif, $siswa] = $this->siswaBinaan();
        Http::fake(['mdm.test/api/v1/siswa/100' => Http::response(['data' => $this->siswaResource(100)])]);

        $data = $this->masukSebagai($musyrif)->getJson("/api/v1/siswa/{$siswa->id}")
            ->assertOk()
            ->assertJsonPath('data.master.status', 'ada')
            ->assertJsonPath('data.master.data.unit', 'Boarding School Putra Harapan')
            ->assertJsonPath('data.master.data.no_hp', '085700001111')
            ->assertJsonPath('data.master.data.orang_tua.nama_ayah', 'Slamet Riyadi')
            ->assertJsonPath('data.master.data.orang_tua.telepon', '081230000001')
            ->json('data.master.data');

        $json = (string) json_encode($data);
        foreach (['3374010101100001', '3374010101100009', '3374010101700001', 'Jl. Rahasia', '5000000'] as $sensitif) {
            $this->assertStringNotContainsString($sensitif, $json);
        }

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/siswa/100')
            && $r->hasHeader('Authorization', 'Bearer token-siboard-uji'));

        // Tidak ada yang disalin ke database.
        $siswa->refresh();
        $this->assertNull($siswa->no_hp);
        $this->assertNull($siswa->email);
    }

    public function test_master_data_mati_atau_data_hilang_tidak_menggagalkan_profil(): void
    {
        [$musyrif, $siswa] = $this->siswaBinaan();
        $this->masukSebagai($musyrif);

        Http::fake(['mdm.test/api/v1/siswa/100' => Http::sequence()
            ->push(['message' => 'Server Error'], 500)
            ->push(['message' => 'Not Found'], 404)]);

        $this->getJson("/api/v1/siswa/{$siswa->id}")
            ->assertOk()
            ->assertJsonPath('data.siswa.name', $siswa->name)
            ->assertJsonPath('data.master.status', 'gagal')
            ->assertJsonPath('data.master.data', null);

        $this->getJson("/api/v1/siswa/{$siswa->id}")
            ->assertOk()
            ->assertJsonPath('data.master.status', 'tidak_ditemukan');
    }

    public function test_halaman_profil_siswa_memuat_detail_master_sebagai_deferred_prop(): void
    {
        [$musyrif, $siswa] = $this->siswaBinaan();
        Http::fake(['mdm.test/api/v1/siswa/100' => Http::response(['data' => $this->siswaResource(100)])]);

        $this->actingAs($musyrif)->get("/asrama/siswa/{$siswa->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Asrama/Siswa/Show')
                ->where('profil.siswa.id', $siswa->id)
                ->missing('master')
                ->loadDeferredProps(fn (AssertableInertia $muat) => $muat
                    ->where('master.status', 'ada')
                    ->where('master.data.orang_tua.nama_ibu', 'Sri Wahyuni')));
    }

    public function test_detail_master_siswa_di_luar_binaan_tetap_ditolak(): void
    {
        [, $siswa] = $this->siswaBinaan();
        $musyrifLain = $this->musyrifUntuk($this->gedungAsrama('L'));

        // Permintaan susulan prop `master` juga diperiksa hak aksesnya.
        $this->actingAs($musyrifLain)->get("/asrama/siswa/{$siswa->id}", [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
            'X-Inertia-Partial-Component' => 'Asrama/Siswa/Show',
            'X-Inertia-Partial-Data' => 'master',
        ])->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_profil_sendiri_pegawai_diambil_dari_karyawan_master(): void
    {
        $guru = User::factory()->guru()->dariMaster(10)->create();
        Http::fake(['mdm.test/api/v1/karyawan/10' => Http::response(['data' => [
            'id' => 10, 'nip' => '198703152015041001', 'nik' => '3374010101870001', 'nama' => $guru->name,
            'unit' => ['id' => 5, 'kode_unit' => 'SMA', 'nama_unit' => 'SMA Putra Harapan'],
            'telepon' => '081227450011', 'email' => 'guru@putraharapan.sch.id', 'alamat' => 'Jl. Rahasia 2',
            'status_kepegawaian' => 'tetap', 'role' => 'guru', 'roles' => ['guru', 'kepala_sekolah'],
        ]])]);

        $this->masukSebagai($guru)->getJson('/api/v1/auth/profil-master')
            ->assertOk()
            ->assertJsonPath('data.status', 'ada')
            ->assertJsonPath('data.data.email', 'guru@putraharapan.sch.id')
            ->assertJsonPath('data.data.no_hp', '081227450011')
            ->assertJsonPath('data.data.unit', 'SMA Putra Harapan')
            ->assertJsonPath('data.data.peran', ['Guru', 'Kepala Sekolah'])
            ->assertJsonMissingPath('data.data.nik')
            ->assertJsonMissingPath('data.data.alamat');

        $this->actingAs($guru)->get('/pengaturan/profil')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->missing('master')
                ->loadDeferredProps(fn (AssertableInertia $muat) => $muat->where('master.data.status_kepegawaian', 'tetap')));
    }

    public function test_akun_lokal_tidak_memanggil_master_data(): void
    {
        $this->masukSebagai(User::factory()->admin()->create())->getJson('/api/v1/auth/profil-master')
            ->assertOk()
            ->assertJsonPath('data.status', 'lokal');

        Http::assertNothingSent();
    }

    public function test_driver_fake_membaca_detail_siswa_dan_pegawai_dari_fixture(): void
    {
        $this->app->instance(MasterDataClient::class, new FakeMasterDataClient((string) config('master_data.fixtures'), 'password'));
        $client = $this->app->make(MasterDataClient::class);

        // siswa.json (orang tua fiktif).
        $rizki = $client->siswa(1);
        $this->assertNotNull($rizki);
        $this->assertSame('Boarding School Putra Harapan', $rizki->unit);
        $this->assertNotNull($rizki->orangTua['nama_ayah'] ?? null);

        // Pegawai disusun dari pengguna.json.
        $fauzi = $client->karyawan(1);
        $this->assertSame('ahmad.fauzi@putraharapan.sch.id', $fauzi?->email);
        $this->assertSame('081227450011', $fauzi->noHp);

        $this->assertNull($client->siswa(999999));
    }
}
