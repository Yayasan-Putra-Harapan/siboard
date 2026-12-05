<?php

namespace Tests\Feature\MasterData;

use App\Enums\KategoriPresensi;
use App\Enums\Role;
use App\Enums\StatusMaster;
use App\Enums\StatusSinkronisasi;
use App\Models\RiwayatSinkronisasi;
use App\Models\User;
use App\Services\MasterData\MasterDataClient;
use App\Services\MasterData\Sinkronisasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuatDataAsrama;
use Tests\Concerns\TiruMasterData;
use Tests\TestCase;

class SinkronisasiPenggunaTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase, TiruMasterData;

    private function sinkron(): RiwayatSinkronisasi
    {
        return app(Sinkronisasi::class)->jalankan(['pengguna'], 'perintah');
    }

    public function test_hanya_siswa_boarding_dan_pegawai_yang_disalin(): void
    {
        $this->tiruDaftarMaster([
            $this->akunSiswaMaster(100, ['nisn' => '0091234501', 'jenis_kelamin' => 'L']),
            $this->akunSiswaMaster(101, ['nisn' => '0091234502', 'jenis_kelamin' => 'P']),
            $this->akunPegawaiMaster(10, ['role' => 'guru', 'nip' => '198703152015041001', 'telepon' => '081227450011'], unit: 'SMA'),
            $this->akunPegawaiMaster(11, ['role' => 'staf', 'nip' => null, 'nuptk' => '3456789012345678']),
            // Dilewati: siswa unit lain, siswa lulus yang belum pernah disalin, pegawai nonaktif,
            // siswa yang sudah dihapus, orang tua, dan akun backoffice Master Data.
            $this->akunSiswaMaster(150, unit: 'SMA'),
            $this->akunSiswaMaster(102, ['status' => 'lulus']),
            $this->akunPegawaiMaster(12, ['is_aktif' => false]),
            $this->akunSiswaMaster(140, akun: ['siswa' => null, 'is_aktif' => false]),
            ['id' => 160, 'name' => 'Orang Tua', 'username' => 'ortu_1', 'email' => 'ortu_1@putraharapan.my.id', 'role' => 'orang_tua', 'unit' => null, 'is_aktif' => true, 'orang_tua_id' => 1],
            ['id' => 1, 'name' => 'Administrator Yayasan', 'username' => null, 'email' => 'admin@yayasan.ac.id', 'role' => 'superadmin', 'unit' => null, 'is_aktif' => true],
        ]);

        $riwayat = $this->sinkron();

        $this->assertSame(StatusSinkronisasi::Sukses, $riwayat->status);
        $this->assertSame(4, $riwayat->ringkasan['pengguna']['jumlah']['dibuat'] ?? null);
        $this->assertSame(6, $riwayat->ringkasan['pengguna']['jumlah']['dilewati'] ?? null);
        $this->assertEqualsCanonicalizing([100, 101, 10, 11], User::query()->pluck('master_user_id')->all());

        $guru = User::query()->where('master_user_id', 10)->sole();
        $this->assertSame(Role::Guru, $guru->role);
        $this->assertNull($guru->kategori, 'Pegawai tidak presensi di SiBoard.');
        $this->assertSame('198703152015041001', $guru->nomor_induk);
        // Kontak & unit hanya ditampilkan, jadi tidak disalin (diambil dari API saat dibutuhkan).
        $this->assertNull($guru->no_hp);
        $this->assertNull($guru->email);
        $this->assertNull($guru->password);

        $staf = User::query()->where('master_user_id', 11)->sole();
        $this->assertSame(Role::Karyawan, $staf->role);
        $this->assertNull($staf->kategori);
        $this->assertSame('3456789012345678', $staf->nomor_induk, 'Tanpa NIP, nomor induk memakai NUPTK.');

        $siswa = User::query()->where('master_user_id', 101)->sole();
        $this->assertSame(Role::Siswa, $siswa->role);
        $this->assertSame('0091234502', $siswa->nomor_induk);
        $this->assertSame('P', $siswa->jenis_kelamin);

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://mdm.test/api/v1/users')
            && $r->hasHeader('Authorization', 'Bearer token-siboard-uji'));
    }

    public function test_sinkron_ulang_memperbarui_identitas_tanpa_menimpa_peran_siboard(): void
    {
        $this->tiruDaftarMaster([$this->akunPegawaiMaster(10, ['nama' => 'Ahmad Fauzi'])]);
        $this->sinkron();

        $user = User::query()->where('master_user_id', 10)->sole();
        $user->update(['role' => Role::Pengelola]);

        $this->tiruDaftarMaster([$this->akunPegawaiMaster(10, ['nama' => 'Ustadz Ahmad Fauzi, Lc.'], ['name' => 'Ustadz Ahmad Fauzi, Lc.'])]);
        $riwayat = $this->sinkron();

        $user->refresh();
        $this->assertSame('Ustadz Ahmad Fauzi, Lc.', $user->name);
        $this->assertSame(Role::Pengelola, $user->role, 'Pengelola adalah hak akses khusus SiBoard.');
        $this->assertSame(Role::Guru, $user->peran_master);
        $this->assertNull($user->kategori);
        $this->assertSame(1, $riwayat->ringkasan['pengguna']['jumlah']['diperbarui'] ?? null);
    }

    public function test_siswa_lulus_dinonaktifkan_keluar_kamar_dan_tokennya_dicabut(): void
    {
        $siswa = User::factory()->siswa('L')->dariMaster(100)->create();
        $penempatan = $this->tempatkan($siswa, $this->kamarDi($this->gedungAsrama('L')));
        $siswa->createToken('android');

        $this->tiruDaftarMaster([$this->akunSiswaMaster(100, ['status' => 'lulus'])]);
        $riwayat = $this->sinkron();

        $siswa->refresh();
        $this->assertFalse($siswa->is_active);
        $this->assertSame(StatusMaster::Lulus, $siswa->status_master);
        $this->assertSame(0, $siswa->tokens()->count());

        $penempatan->refresh();
        $this->assertSame(now()->format('Y-m-d'), $penempatan->tanggal_keluar?->format('Y-m-d'));
        $this->assertStringContainsString('Lulus', (string) $penempatan->alasan_keluar);

        $jumlah = $riwayat->ringkasan['pengguna']['jumlah'] ?? [];
        $this->assertSame(1, $jumlah['dinonaktifkan'] ?? null);
        $this->assertSame(1, $jumlah['penempatan_ditutup'] ?? null);
    }

    public function test_siswa_yang_pindah_dari_unit_boarding_menjadi_di_luar_cakupan(): void
    {
        $siswa = User::factory()->siswa()->dariMaster(100)->create();
        $this->tiruDaftarMaster([$this->akunSiswaMaster(100, unit: 'SMA')]);

        $this->sinkron();

        $siswa->refresh();
        $this->assertFalse($siswa->is_active);
        $this->assertSame(StatusMaster::DiLuarCakupan, $siswa->status_master);
    }

    public function test_siswa_yang_dihapus_di_master_data_dinonaktifkan_dengan_identitas_terakhir(): void
    {
        $siswa = User::factory()->siswa('P')->dariMaster(100)->create(['nomor_induk' => '0091234599']);
        $this->tiruDaftarMaster([$this->akunSiswaMaster(100, akun: ['siswa' => null, 'is_aktif' => false])]);

        $this->sinkron();

        $siswa->refresh();
        $this->assertFalse($siswa->is_active);
        $this->assertSame(StatusMaster::Dihapus, $siswa->status_master);
        $this->assertSame('0091234599', $siswa->nomor_induk, 'Data terakhir tetap tersimpan untuk riwayat.');
        $this->assertSame('P', $siswa->jenis_kelamin);
    }

    public function test_akun_yang_tidak_lagi_dikirim_master_data_ditandai_dihapus(): void
    {
        $tetap = User::factory()->siswa()->dariMaster(100)->create();
        $hilang = User::factory()->guru()->dariMaster(10)->create();
        $lokal = User::factory()->admin()->create();
        $this->tiruDaftarMaster([$this->akunSiswaMaster(100)]);

        $riwayat = $this->sinkron();

        $this->assertTrue($tetap->fresh()?->is_active);
        $this->assertFalse($hilang->fresh()?->is_active);
        $this->assertSame(StatusMaster::Dihapus, $hilang->fresh()?->status_master);
        $this->assertTrue($lokal->fresh()?->is_active, 'Akun lokal tidak tersentuh sinkronisasi.');
        $this->assertSame(1, $riwayat->ringkasan['pengguna']['jumlah']['hilang'] ?? null);
    }

    public function test_siswa_yang_kembali_aktif_diaktifkan_lagi(): void
    {
        $siswa = User::factory()->siswa()->dariMaster(100)->create(['is_active' => false, 'status_master' => StatusMaster::Mutasi]);
        $this->tiruDaftarMaster([$this->akunSiswaMaster(100)]);

        $riwayat = $this->sinkron();

        $this->assertTrue($siswa->fresh()?->is_active);
        $this->assertSame(1, $riwayat->ringkasan['pengguna']['jumlah']['diaktifkan_kembali'] ?? null);
    }

    public function test_akun_lokal_dengan_email_sama_ditautkan_bukan_diduplikasi(): void
    {
        $lokal = User::factory()->musyrif()->create(['email' => 'pegawai10@putraharapan.sch.id']);
        $this->tiruDaftarMaster([$this->akunPegawaiMaster(10, ['role' => 'guru', 'roles' => ['guru', 'musyrif']])]);

        $riwayat = $this->sinkron();

        $lokal->refresh();
        $this->assertSame(1, User::query()->count());
        $this->assertSame(10, $lokal->master_user_id);
        $this->assertNull($lokal->password, 'Setelah tertaut, kata sandi mengikuti Master Data.');
        $this->assertSame(Role::Musyrif, $lokal->role, 'Sejak tertaut, peran mengikuti Master Data (guru + musyrif).');
        $this->assertSame(Role::Musyrif, $lokal->peran_master);
        $this->assertSame(1, $riwayat->ringkasan['pengguna']['jumlah']['ditautkan'] ?? null);
    }

    public function test_peran_pegawai_dibaca_dari_daftar_roles_master_data(): void
    {
        $this->tiruDaftarMaster([
            // Peran utama staf, tetapi juga mengajar -> guru.
            $this->akunPegawaiMaster(10, ['role' => 'staf', 'roles' => ['staf', 'guru']]),
            // Peran baru Master Data (menu Karyawan) -> karyawan.
            $this->akunPegawaiMaster(11, ['role' => 'pustakawan', 'roles' => ['pustakawan']]),
            // Respons lama tanpa `roles` tetap dibaca dari `role`.
            $this->akunPegawaiMaster(12, ['role' => 'guru']),
        ]);

        $this->sinkron();

        $peran = User::query()->orderBy('master_user_id')->get()->mapWithKeys(fn (User $u) => [$u->master_user_id => [$u->role, $u->kategori]]);
        $this->assertSame([Role::Guru, null], $peran[10]);
        $this->assertSame([Role::Karyawan, null], $peran[11]);
        $this->assertSame([Role::Guru, null], $peran[12]);
    }

    public function test_guru_dan_karyawan_mengikuti_perubahan_di_master_data(): void
    {
        $this->tiruDaftarMaster([
            $this->akunPegawaiMaster(10, ['role' => 'guru', 'roles' => ['guru']]),
            $this->akunPegawaiMaster(11, ['role' => 'guru', 'roles' => ['guru']]),
            $this->akunPegawaiMaster(12, ['role' => 'guru', 'roles' => ['guru']]),
        ]);
        $this->sinkron();

        // 12 dijadikan pengelola di SiBoard.
        User::query()->where('master_user_id', 12)->sole()->update(['role' => Role::Pengelola]);

        // Di Master Data ketiganya dipindah dari menu Guru ke menu Karyawan.
        $this->tiruDaftarMaster([
            $this->akunPegawaiMaster(10, ['role' => 'staf', 'roles' => ['staf']]),
            $this->akunPegawaiMaster(11, ['role' => 'staf', 'roles' => ['staf']]),
            $this->akunPegawaiMaster(12, ['role' => 'staf', 'roles' => ['staf']]),
        ]);
        $riwayat = $this->sinkron();

        $user = fn (int $id) => User::query()->where('master_user_id', $id)->sole();
        $this->assertSame([Role::Karyawan, null], [$user(10)->role, $user(10)->kategori]);
        $this->assertSame([Role::Karyawan, null], [$user(11)->role, $user(11)->kategori]);
        $this->assertSame(Role::Pengelola, $user(12)->role, 'Peran khusus SiBoard tidak ditimpa.');
        $this->assertSame(Role::Karyawan, $user(12)->peran_master, 'Peran Master Data-nya tetap tercatat.');
        // Ketiganya berubah: 10 & 11 perannya, 12 peran_master-nya.
        $this->assertSame(3, $riwayat->ringkasan['pengguna']['jumlah']['diperbarui'] ?? null);
    }

    public function test_musyrif_ditetapkan_di_master_data(): void
    {
        $gedung = $this->gedungAsrama('L');
        $this->tiruDaftarMaster([
            // Guru yang juga musyrif di Master Data -> musyrif di SiBoard (didahulukan dari guru).
            $this->akunPegawaiMaster(10, ['role' => 'guru', 'roles' => ['guru', 'musyrif']]),
            // Peran utama musyrif.
            $this->akunPegawaiMaster(11, ['role' => 'musyrif', 'roles' => ['musyrif']]),
        ]);
        $this->sinkron();

        $musyrif = User::query()->where('master_user_id', 10)->sole();
        $this->assertSame(Role::Musyrif, $musyrif->role);
        $this->assertSame(Role::Musyrif, $musyrif->peran_master);
        $this->assertSame(Role::Musyrif, User::query()->where('master_user_id', 11)->value('role'));
        $this->assertNull($musyrif->kategori, 'Musyrif presensi di aplikasi Presensi Pegawai.');
        $gedung->musyrif()->attach($musyrif);

        // Peran musyrif dicabut di Master Data -> kembali guru dan penugasan gedungnya dilepas.
        $this->tiruDaftarMaster([
            $this->akunPegawaiMaster(10, ['role' => 'guru', 'roles' => ['guru']]),
            $this->akunPegawaiMaster(11, ['role' => 'musyrif', 'roles' => ['musyrif']]),
        ]);
        $riwayat = $this->sinkron();

        $this->assertSame(Role::Guru, $musyrif->refresh()->role);
        $this->assertSame(0, $gedung->musyrif()->count());
        $this->assertSame(1, $riwayat->ringkasan['pengguna']['jumlah']['penugasan_musyrif_dilepas'] ?? null);
    }

    public function test_peran_harus_cocok_dengan_identitas_master_data(): void
    {
        // Akun lokal lama berperan admin ternyata siswa di Master Data -> menjadi siswa.
        $lokal = User::factory()->admin()->create(['email' => '0000000100@siswa.putraharapan.my.id']);
        $this->tiruDaftarMaster([$this->akunSiswaMaster(100)]);

        $this->sinkron();

        $this->assertSame(Role::Siswa, $lokal->fresh()?->role);
        $this->assertSame(KategoriPresensi::Siswa, $lokal->fresh()?->kategori);
    }

    public function test_konflik_dicatat_tanpa_menghentikan_sinkronisasi(): void
    {
        // Akun lain sudah memakai NISN siswa A sebagai nomor induk.
        User::factory()->guru()->create(['nomor_induk' => '0091234501']);
        $this->tiruDaftarMaster([
            $this->akunSiswaMaster(100, ['nisn' => '0091234501', 'nama_lengkap' => 'Siswa A'], ['name' => 'Siswa A']),
            $this->akunSiswaMaster(101, ['nisn' => '0091234502']),
        ]);

        $riwayat = $this->sinkron();

        $this->assertSame(StatusSinkronisasi::Sukses, $riwayat->status);
        $this->assertNull(User::query()->where('master_user_id', 100)->first());
        $this->assertNotNull(User::query()->where('master_user_id', 101)->first());
        $this->assertSame(1, $riwayat->ringkasan['pengguna']['jumlah']['konflik'] ?? null);
        $this->assertStringContainsString('Siswa A', $riwayat->ringkasan['pengguna']['konflik'][0] ?? '');
        $this->assertStringContainsString('1 konflik', (string) $riwayat->pesan);
    }

    public function test_semua_halaman_daftar_ditarik(): void
    {
        config(['master_data.per_halaman' => 2]);
        $this->tiruDaftarMaster(array_map(fn (int $i) => $this->akunSiswaMaster(100 + $i), range(1, 5)));

        $this->sinkron();

        $this->assertSame(5, User::query()->count());
        Http::assertSentCount(3);
    }

    public function test_master_data_error_dicatat_gagal_tanpa_mengubah_data(): void
    {
        $user = User::factory()->siswa()->dariMaster(100)->create();
        Http::fake(['mdm.test/*' => Http::response(['message' => 'Server Error'], 500)]);

        $riwayat = $this->sinkron();

        $this->assertSame(StatusSinkronisasi::Gagal, $riwayat->status);
        $this->assertStringContainsString('500', (string) $riwayat->pesan);
        $this->assertTrue($user->fresh()?->is_active);
    }

    public function test_token_ditolak_menghasilkan_pesan_yang_jelas(): void
    {
        Http::fake(['mdm.test/*' => Http::response(['message' => 'Unauthenticated.'], 401)]);

        $this->assertStringContainsString('MDM_API_TOKEN', (string) $this->sinkron()->pesan);
    }

    public function test_tanpa_token_tidak_memanggil_master_data(): void
    {
        config(['master_data.token' => null]);
        $this->app->forgetInstance(MasterDataClient::class);

        $riwayat = $this->sinkron();

        $this->assertSame(StatusSinkronisasi::Gagal, $riwayat->status);
        $this->assertStringContainsString('MDM_API_TOKEN belum diisi', (string) $riwayat->pesan);
        Http::assertNothingSent();
    }

    public function test_respons_kosong_tidak_menonaktifkan_semua_akun(): void
    {
        $user = User::factory()->siswa()->dariMaster(100)->create();
        $this->tiruDaftarMaster([]);

        $riwayat = $this->sinkron();

        $this->assertSame(StatusSinkronisasi::Gagal, $riwayat->status);
        $this->assertStringContainsString('0 pengguna', (string) $riwayat->pesan);
        $this->assertTrue($user->fresh()?->is_active);
    }

    public function test_respons_tidak_sesuai_kontrak_dicatat_gagal(): void
    {
        Http::fake(['mdm.test/api/v1/users*' => Http::response(['data' => [['id' => 5, 'name' => 'Tanpa Email']], 'meta' => ['last_page' => 1]])]);

        $riwayat = $this->sinkron();

        $this->assertSame(StatusSinkronisasi::Gagal, $riwayat->status);
        $this->assertStringContainsString("tanpa field 'email'", (string) $riwayat->pesan);
    }
}
