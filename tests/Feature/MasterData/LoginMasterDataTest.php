<?php

namespace Tests\Feature\MasterData;

use App\Enums\KategoriPresensi;
use App\Enums\Role;
use App\Enums\StatusMaster;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\TiruMasterData;
use Tests\TestCase;

class LoginMasterDataTest extends TestCase
{
    use RefreshDatabase, TiruMasterData;

    public function test_siswa_masuk_dengan_nisn_lewat_master_data_dan_langsung_disalin(): void
    {
        $akun = $this->akunSiswaMaster(500, ['nisn' => '0091234501', 'nama_lengkap' => 'Muhammad Rizki', 'jenis_kelamin' => 'L']);
        $this->tiruLoginMaster($akun);

        $respons = $this->postJson('/api/v1/auth/login', [
            'login' => '0091234501', 'password' => 'rahasia-master', 'perangkat' => 'android',
        ])->assertOk()
            ->assertJsonPath('user.role', 'siswa')
            ->assertJsonPath('user.sumber', 'master')
            ->assertJsonPath('user.nomor_induk', '0091234501');

        $user = User::query()->where('master_user_id', 500)->sole();
        $this->assertSame(Role::Siswa, $user->role);
        $this->assertSame(KategoriPresensi::Siswa, $user->kategori);
        $this->assertSame(5500, $user->master_siswa_id);
        $this->assertSame('L', $user->jenis_kelamin);
        // Hanya kolom untuk mencari/memfilter yang disalin; email & nomor HP tetap di Master Data.
        $this->assertNull($user->email);
        $this->assertNull($user->no_hp);
        $this->assertSame(StatusMaster::Aktif, $user->status_master);
        $this->assertNull($user->password, 'Kata sandi akun Master Data tidak boleh disimpan di SiBoard.');
        $this->assertSame('android', $user->tokens()->sole()->name);

        // Kredensial diteruskan apa adanya, lalu token Master Data langsung dicabut.
        Http::assertSent(fn (Request $r) => $r->url() === 'https://mdm.test/api/v1/auth/login'
            && $r['login'] === '0091234501' && $r['device_name'] === 'siboard');
        Http::assertSent(fn (Request $r) => $r->url() === 'https://mdm.test/api/v1/auth/logout'
            && $r->hasHeader('Authorization', 'Bearer sk-yayasan-ph-tokenpenggunauji'));

        $this->withToken((string) $respons->json('token'))->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.terkunci.0', 'name');
    }

    public function test_kata_sandi_salah_di_master_data_ditolak(): void
    {
        $this->tiruLoginMaster($this->akunSiswaMaster(500));

        $this->postJson('/api/v1/auth/login', ['login' => '0000000500', 'password' => 'salah'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['login' => 'kata sandi salah']);

        $this->assertSame(0, User::query()->count());
    }

    public function test_akun_nonaktif_di_master_data_ditolak(): void
    {
        $this->tiruLoginMaster($this->akunSiswaMaster(500, akun: ['is_aktif' => false]));

        $this->postJson('/api/v1/auth/login', ['login' => '0000000500', 'password' => 'rahasia-master'])
            ->assertJsonValidationErrors(['login' => 'non-aktif di Master Data']);
    }

    public function test_master_data_tidak_bisa_dihubungi_mengembalikan_503(): void
    {
        Http::fake(['mdm.test/*' => Http::failedConnection()]);

        $this->postJson('/api/v1/auth/login', ['login' => '0091234501', 'password' => 'apa-saja'])
            ->assertStatus(503)
            ->assertJsonPath('message', fn (string $pesan) => str_contains($pesan, 'Master Data'));
    }

    public function test_akun_master_di_luar_cakupan_siboard_ditolak(): void
    {
        // Siswa SMA (bukan unit Boarding) dan orang tua tidak memakai SiBoard.
        $this->tiruLoginMaster($this->akunSiswaMaster(600, unit: 'SMA'));

        $this->postJson('/api/v1/auth/login', ['login' => '0000000600', 'password' => 'rahasia-master'])
            ->assertJsonValidationErrors(['login' => 'tidak termasuk pengguna SiBoard']);

        $this->assertSame(0, User::query()->count());
    }

    public function test_akun_lokal_diperiksa_di_siboard_tanpa_menghubungi_master_data(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@siboard.test']);

        $this->postJson('/api/v1/auth/login', ['login' => 'ADMIN@siboard.test', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.id', $admin->id)
            ->assertJsonPath('user.sumber', 'lokal');

        Http::assertNothingSent();
    }

    public function test_akun_tertaut_selalu_diperiksa_ke_master_data_bukan_kata_sandi_lokal(): void
    {
        // Sisa hash kata sandi lama tidak boleh bisa dipakai setelah akun tertaut ke Master Data.
        $guru = User::factory()->guru()->dariMaster(700)->create(['email' => 'pegawai700@putraharapan.sch.id']);
        $guru->forceFill(['password' => Hash::make('sandi-lama')])->save();
        $this->tiruLoginMaster($this->akunPegawaiMaster(700));

        $this->postJson('/api/v1/auth/login', ['login' => 'pegawai700@putraharapan.sch.id', 'password' => 'sandi-lama'])
            ->assertJsonValidationErrors('login');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/auth/login'));
    }

    public function test_login_memperbarui_identitas_tanpa_mengubah_peran_siboard(): void
    {
        // Pengelola adalah hak akses khusus SiBoard: tidak ditimpa Master Data.
        User::factory()->pengelola()->dariMaster(700)->create(['name' => 'Nama Lama']);
        $this->tiruLoginMaster($this->akunPegawaiMaster(700, ['nama' => 'Ustadz Nama Baru'], ['name' => 'Ustadz Nama Baru']));

        $this->postJson('/api/v1/auth/login', ['login' => 'pegawai700@putraharapan.sch.id', 'password' => 'rahasia-master'])
            ->assertOk()
            ->assertJsonPath('user.name', 'Ustadz Nama Baru')
            ->assertJsonPath('user.role', 'pengelola');

        $this->assertSame(1, User::query()->count());
    }

    public function test_akun_lulus_yang_masih_tersalin_tidak_bisa_masuk(): void
    {
        // Master Data masih menerima kredensialnya, tetapi siswa sudah lulus (akun SiBoard nonaktif).
        $siswa = User::factory()->siswa()->dariMaster(500)->create();
        $this->tiruLoginMaster($this->akunSiswaMaster(500, ['status' => 'lulus'], ['is_aktif' => true]));

        $this->postJson('/api/v1/auth/login', ['login' => '0000000500', 'password' => 'rahasia-master'])
            ->assertJsonValidationErrors(['login' => 'Lulus']);

        $this->assertFalse($siswa->fresh()?->is_active);
        $this->assertSame(0, $siswa->tokens()->count());
    }
}
