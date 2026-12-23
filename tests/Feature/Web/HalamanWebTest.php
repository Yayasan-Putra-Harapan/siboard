<?php

namespace Tests\Feature\Web;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuatDataAsrama;
use Tests\TestCase;

/**
 * Antarmuka web (Inertia): setiap halaman merender komponen React yang benar untuk peran yang
 * berhak, dan halaman Galat 403 untuk peran lain. Matriksnya sama dengan REST API (HakAksesTest).
 */
class HalamanWebTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase;

    /**
     * @return array<string, array{string, string, list<string>}>
     */
    public static function halaman(): array
    {
        $semua = ['admin', 'pengelola', 'musyrif', 'guru', 'karyawan', 'siswa'];
        $petugas = ['admin', 'pengelola', 'musyrif'];
        $kelola = ['admin', 'pengelola'];

        return [
            'dasbor' => ['/dasbor', 'Dasbor', $semua],
            'profil' => ['/pengaturan/profil', 'Pengaturan/Profil', $semua],
            'kata sandi' => ['/pengaturan/kata-sandi', 'Pengaturan/KataSandi', $semua],
            'tampilan' => ['/pengaturan/tampilan', 'Pengaturan/Tampilan', $semua],
            'pengguna' => ['/master/pengguna', 'Master/Pengguna', ['admin']],
            'gedung' => ['/master/gedung', 'Master/Gedung/Index', $kelola],
            'kategori pelanggaran' => ['/asrama/kategori-pelanggaran', 'Asrama/KategoriPelanggaran', $kelola],
            'pengumuman' => ['/asrama/pengumuman', 'Asrama/Pengumuman', $kelola],
            'sesi presensi' => ['/presensi/sesi', 'Presensi/Sesi', $kelola],
            'pantau presensi' => ['/presensi/pantau', 'Presensi/Pantau', $petugas],
            'rekap presensi' => ['/presensi/rekap', 'Presensi/Rekap', $petugas],
            'hari libur' => ['/presensi/hari-libur', 'Presensi/HariLibur', $kelola],
            'presensi saya' => ['/presensi', 'Presensi/Index', ['siswa']],
            'kamar' => ['/asrama/kamar', 'Asrama/Kamar/Index', $petugas],
            'monitoring siswa' => ['/asrama/siswa', 'Asrama/Siswa/Index', $petugas],
            'pelanggaran' => ['/asrama/pelanggaran', 'Asrama/Pelanggaran/Index', $petugas],
            'kunjungan' => ['/asrama/kunjungan', 'Asrama/Kunjungan', $petugas],
            'kesehatan' => ['/asrama/kesehatan', 'Asrama/Kesehatan', $petugas],
            'izin' => ['/asrama/izin', 'Asrama/Izin', [...$petugas, 'siswa']],
        ];
    }

    /**
     * @param  list<string>  $boleh
     */
    #[DataProvider('halaman')]
    public function test_halaman_hanya_terbuka_untuk_peran_yang_berhak(string $url, string $komponen, array $boleh): void
    {
        foreach (Role::cases() as $role) {
            $respons = $this->actingAs(User::factory()->role($role)->create())->get($url);

            if (in_array($role->value, $boleh, true)) {
                $respons->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component($komponen));
            } else {
                $respons->assertForbidden()->assertInertia(fn (AssertableInertia $page) => $page
                    ->component('Galat')
                    ->where('status', 403));
            }
        }
    }

    public function test_folder_halaman_inertia_ditulis_persis_seperti_di_disk(): void
    {
        // Di Windows huruf besar/kecil tidak dibedakan, jadi salah tulis baru ketahuan di Linux (CI, server).
        foreach ((array) config('inertia.pages.paths') as $folder) {
            $this->assertContains(basename($folder), scandir(dirname($folder)) ?: [], "Folder halaman {$folder} tidak ada (periksa huruf besar/kecil).");
        }
    }

    public function test_props_bersama_berisi_akun_dan_referensi(): void
    {
        $musyrif = User::factory()->musyrif()->create();

        $this->actingAs($musyrif)->get('/dasbor')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.user.id', $musyrif->id)
            ->where('auth.user.role', 'musyrif')
            ->where('auth.user.can.petugasAsrama', true)
            ->has('referensi.role', count(Role::cases()))
            ->has('dasbor.petugas.hunian'));
    }

    /**
     * Regresi: resource bersarang (siswa di dalam izin) dulu sampai di React sebagai {data: {...}},
     * sehingga route() Ziggy gagal dan dasbor petugas kosong/hitam.
     */
    public function test_siswa_bersarang_di_props_berupa_objek_datar(): void
    {
        $gedung = $this->gedungAsrama();
        $musyrif = $this->musyrifUntuk($gedung);
        $siswa = $this->siswaDi($gedung);
        Storage::fake('local');
        $this->actingAs($siswa)->post('/asrama/izin', [
            'jenis' => 'keluar', 'tujuan' => 'Toko buku', 'alasan' => 'Beli buku', 'mulai' => now()->addHour()->format('Y-m-d H:i'),
            'rencana_kembali' => now()->addHours(3)->format('Y-m-d H:i'), 'bukti' => UploadedFile::fake()->image('bukti.jpg'),
        ]);

        $this->actingAs($musyrif)->get('/dasbor')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('dasbor.petugas.izin_menunggu.0.siswa.id', $siswa->id)
            ->missing('dasbor.petugas.izin_menunggu.0.siswa.data'));

        $this->get('/asrama/izin')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('izin.data.0.siswa.id', $siswa->id));
    }

    public function test_halaman_izin_berisi_daftar_jumlah_dan_opsi_siswa(): void
    {
        $gedung = $this->gedungAsrama();
        $musyrif = $this->musyrifUntuk($gedung);
        $siswa = $this->siswaDi($gedung);
        Storage::fake('local');
        $this->actingAs($siswa)->post('/asrama/izin', [
            'jenis' => 'keluar', 'tujuan' => 'Toko buku', 'alasan' => 'Beli buku', 'mulai' => now()->addHour()->format('Y-m-d H:i'),
            'rencana_kembali' => now()->addHours(3)->format('Y-m-d H:i'), 'bukti' => UploadedFile::fake()->image('bukti.jpg'),
        ]);

        $this->actingAs($musyrif)->get('/asrama/izin?tab=menunggu')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Asrama/Izin')
            ->has('izin.data', 1)
            ->where('izin.jumlah.menunggu', 1)
            ->has('izin.meta')
            ->has('opsiSiswa', 1));

        // Siswa melihat izinnya sendiri dan tidak menerima daftar siswa.
        $this->actingAs($siswa)->get('/asrama/izin')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('izin.data', 1)
            ->has('opsiSiswa', 0));
    }

    public function test_detail_kamar_di_luar_binaan_menampilkan_galat_403(): void
    {
        $binaan = $this->gedungAsrama();
        $musyrif = $this->musyrifUntuk($binaan);
        $kamarLain = $this->kamarDi($this->gedungAsrama());

        $this->actingAs($musyrif)->get("/asrama/kamar/{$kamarLain->id}")
            ->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Galat')
                ->where('pesan', 'Kamar ini di luar wilayah binaan Anda.'));
    }

    public function test_detail_kamar_untuk_pengelola_berisi_opsi_penempatan(): void
    {
        $gedung = $this->gedungAsrama('L');
        $kamar = $this->kamarDi($gedung);
        User::factory()->siswa('L')->create();

        $this->actingAs(User::factory()->pengelola()->create())->get("/asrama/kamar/{$kamar->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Asrama/Kamar/Show')
                ->where('kamar.id', $kamar->id)
                ->has('kamar.penghuni_aktif')
                ->has('opsiSiswaTanpaKamar', 1));
    }

    public function test_data_yang_tidak_ada_menampilkan_galat_404(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/asrama/siswa/999999')
            ->assertNotFound()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Galat')->where('status', 404));
    }

    public function test_halaman_pengguna_menyertakan_status_sinkronisasi(): void
    {
        User::factory()->siswa()->dariMaster()->count(2)->create();

        $this->actingAs(User::factory()->admin()->create())->get('/master/pengguna?sumber=master')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Master/Pengguna')
                ->where('pengguna.meta.total', 2)
                ->where('pengguna.data.0.sumber', 'master')
                ->where('sinkronisasi.meta.jumlah.pengguna_master', 2)
                ->has('sinkronisasi.data'));
    }

    public function test_editor_area_menerima_titik_tengah_peta_dari_config(): void
    {
        $gedung = $this->gedungAsrama();

        $this->actingAs(User::factory()->pengelola()->create())->get("/master/gedung/{$gedung->id}/area")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Master/Gedung/Area')
                ->where('gedung.id', $gedung->id)
                ->where('peta.lat', (float) config('asrama.peta.lat'))
                ->has('semua.data', 1));
    }
}
