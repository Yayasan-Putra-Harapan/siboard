<?php

namespace Tests\Feature\Web;

use App\Models\Izin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuatDataAsrama;
use Tests\Concerns\TiruMasterData;
use Tests\TestCase;

/**
 * Login dengan sesi, dan aksi tulis lewat antarmuka web: redirect + toast (flash Inertia),
 * error validasi ke formulir, dan aksi yang ditolak menjadi toast error.
 */
class SesiDanAksiWebTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase, TiruMasterData;

    public function test_beranda_menampilkan_landing_page_untuk_tamu(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Landing')
            ->where('auth.user', null));
    }

    public function test_tamu_diarahkan_ke_halaman_login(): void
    {
        $this->get('/asrama/izin')->assertRedirect('/login');

        $this->get('/login')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Auth/Login')
            ->where('auth.user', null));
    }

    public function test_akun_lokal_masuk_dengan_sesi_lalu_kembali_ke_halaman_tujuan(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@siboard.test']);

        $this->get('/master/pengguna');
        $this->post('/login', ['login' => 'Admin@siboard.test', 'password' => 'password'])
            ->assertRedirect('/master/pengguna');

        $this->assertAuthenticatedAs($admin);
        Http::assertNothingSent();
    }

    public function test_akun_master_data_masuk_dengan_nisn_lewat_web(): void
    {
        $this->tiruLoginMaster($this->akunSiswaMaster(500, ['nisn' => '0091234501']));

        $this->post('/login', ['login' => '0091234501', 'password' => 'rahasia-master'])
            ->assertRedirect('/dasbor');

        $siswa = User::query()->where('master_user_id', 500)->sole();
        $this->assertAuthenticatedAs($siswa);
        $this->assertNull($siswa->password);
    }

    public function test_kata_sandi_salah_kembali_ke_formulir_dengan_galat(): void
    {
        User::factory()->create(['email' => 'guru@siboard.test']);

        $this->from('/login')->post('/login', ['login' => 'guru@siboard.test', 'password' => 'salah'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['login' => 'Email/NISN/NIP atau kata sandi salah.']);

        $this->assertGuest();
    }

    public function test_master_data_mati_saat_login_web_tampil_di_formulir(): void
    {
        Http::fake(['mdm.test/*' => Http::failedConnection()]);

        $this->from('/login')->post('/login', ['login' => '0091234501', 'password' => 'x'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('login');

        $this->assertStringContainsString('Master Data', (string) session('errors')?->first('login'));
    }

    public function test_keluar_mengakhiri_sesi(): void
    {
        $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_akun_yang_dinonaktifkan_langsung_dikeluarkan_dari_sesi(): void
    {
        $user = User::factory()->nonaktif()->create();

        $this->actingAs($user)->get('/dasbor')
            ->assertRedirect('/login')
            ->assertInertiaFlash('toast.jenis', 'error');

        $this->assertGuest();
    }

    public function test_aksi_berhasil_kembali_ke_halaman_dengan_toast_sukses(): void
    {
        $gedung = $this->gedungAsrama();
        $siswa = $this->siswaDi($gedung);

        Storage::fake('local');
        $this->actingAs($siswa)->from('/asrama/izin')->post('/asrama/izin', [
            'jenis' => 'keluar', 'tujuan' => 'Toko buku', 'alasan' => 'Membeli buku',
            'mulai' => now()->addHour()->format('Y-m-d H:i'),
            'rencana_kembali' => now()->addHours(3)->format('Y-m-d H:i'), 'bukti' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertRedirect('/asrama/izin')
            ->assertInertiaFlash('toast', ['jenis' => 'success', 'pesan' => 'Pengajuan izin terkirim. Tunggu persetujuan musyrif/pengelola.']);

        $this->assertSame(1, Izin::query()->where('siswa_id', $siswa->id)->count());
    }

    public function test_galat_validasi_kembali_ke_formulir(): void
    {
        $this->actingAs(User::factory()->pengelola()->create())->from('/asrama/kamar')
            ->post('/asrama/kamar', ['nama' => ''])
            ->assertRedirect('/asrama/kamar')
            ->assertSessionHasErrors(['gedung_id', 'nama', 'kapasitas']);
    }

    public function test_aksi_yang_ditolak_menjadi_toast_galat(): void
    {
        $guru = User::factory()->guru()->dariMaster()->create();

        $this->actingAs(User::factory()->admin()->create())->from('/master/pengguna')
            ->delete("/master/pengguna/{$guru->id}")
            ->assertRedirect('/master/pengguna')
            ->assertInertiaFlash('toast.jenis', 'error');

        $this->assertNotNull($guru->fresh());
    }

    public function test_hak_akses_data_saat_menyimpan_menjadi_toast_galat(): void
    {
        $musyrif = $this->musyrifUntuk($this->gedungAsrama());
        $siswaLain = $this->siswaDi($this->gedungAsrama());

        $this->actingAs($musyrif)->from('/asrama/pelanggaran')->post('/asrama/pelanggaran', [
            'siswa_id' => $siswaLain->id, 'kategori_pelanggaran_id' => $this->kategoriPelanggaran()->id,
            'tanggal' => now()->format('Y-m-d'),
        ])->assertRedirect('/asrama/pelanggaran')
            ->assertInertiaFlash('toast', ['jenis' => 'error', 'pesan' => 'Siswa ini di luar wilayah binaan Anda.']);
    }

    public function test_menghapus_pelanggaran_dari_halaman_detail_kembali_ke_daftar(): void
    {
        $gedung = $this->gedungAsrama();
        $musyrif = $this->musyrifUntuk($gedung);
        $siswa = $this->siswaDi($gedung);
        $this->actingAs($musyrif)->post('/asrama/pelanggaran', [
            'siswa_id' => $siswa->id, 'kategori_pelanggaran_id' => $this->kategoriPelanggaran()->id,
            'tanggal' => now()->format('Y-m-d'),
        ]);
        $id = $siswa->pelanggaran()->value('id');

        $this->actingAs(User::factory()->pengelola()->create())->from("/asrama/pelanggaran/{$id}")
            ->delete("/asrama/pelanggaran/{$id}")
            ->assertRedirect('/asrama/pelanggaran');
    }

    public function test_sinkronisasi_dari_halaman_pengguna(): void
    {
        $this->tiruDaftarMaster([$this->akunSiswaMaster(100)], [$this->bangunanMaster(7, 'GDG-ASR-PA')]);

        $this->actingAs(User::factory()->admin()->create())->from('/master/pengguna')
            ->post('/master/sinkronisasi')
            ->assertRedirect('/master/pengguna')
            ->assertInertiaFlash('toast', ['jenis' => 'success', 'pesan' => 'Sinkronisasi selesai. Pengguna: 1 dibuat. Gedung: 1 dibuat.']);
    }

    public function test_sinkronisasi_gagal_menjadi_toast_galat(): void
    {
        Http::fake(['mdm.test/*' => Http::response([], 500)]);

        $this->actingAs(User::factory()->admin()->create())->from('/master/pengguna')
            ->post('/master/sinkronisasi')
            ->assertRedirect('/master/pengguna')
            ->assertInertiaFlash('toast.jenis', 'error');
    }

    public function test_profil_akun_master_ditolak_bila_identitas_diubah(): void
    {
        $siswa = User::factory()->siswa()->dariMaster()->create();

        $this->actingAs($siswa)->from('/pengaturan/profil')
            ->put('/pengaturan/profil', ['name' => 'Nama Lain', 'email' => $siswa->email, 'no_hp' => '0812'])
            ->assertSessionHasErrors(['name' => 'Nama dikelola Master Data dan tidak bisa diubah di SiBoard.']);

        $this->actingAs($siswa)->from('/pengaturan/kata-sandi')
            ->put('/pengaturan/kata-sandi', ['kata_sandi_lama' => 'x', 'password' => 'baru-12345', 'password_confirmation' => 'baru-12345'])
            ->assertRedirect('/pengaturan/kata-sandi')
            ->assertInertiaFlash('toast.jenis', 'error');
    }
}
