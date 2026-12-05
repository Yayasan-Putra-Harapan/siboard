<?php

namespace Tests\Feature\Presensi;

use App\Enums\JenisGedung;
use App\Models\Gedung;
use App\Models\SesiPresensi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuatDataAsrama;
use Tests\TestCase;

/**
 * Pengaturan sesi presensi oleh admin/pengelola: tambah, ubah, hapus, validasi jam, dan aturan
 * bentrok jadwal. Web (Inertia) dan REST API memakai Service yang sama.
 */
class SesiPresensiTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase;

    private Gedung $masjid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->masjid = Gedung::factory()->jenis(JenisGedung::Masjid)->denganArea()->create(['nama' => 'Masjid Yayasan']);
    }

    /**
     * @param  array<string, mixed>  $ubah
     * @return array<string, mixed>
     */
    private function isian(array $ubah = []): array
    {
        return [
            'nama' => 'Sesi Pagi',
            'kategori' => ['siswa'],
            'hari' => [1, 2, 3, 4, 5, 6, 7],
            'jam_mulai' => '06:00',
            'jam_selesai' => '07:00',
            'batas_tepat_waktu' => '06:30',
            'peruntukan' => null,
            'gedung_ids' => [$this->masjid->id],
            'keterangan' => null,
            'is_active' => true,
            ...$ubah,
        ];
    }

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function sesi(array $atribut = []): SesiPresensi
    {
        $sesi = SesiPresensi::query()->create([
            'nama' => 'Subuh Berjamaah',
            'kategori' => ['siswa'],
            'hari' => [1, 2, 3, 4, 5, 6, 7],
            'jam_mulai' => '04:15',
            'jam_selesai' => '05:00',
            'batas_tepat_waktu' => '04:30',
            'is_active' => true,
            ...$atribut,
        ]);
        $sesi->gedung()->sync([$this->masjid->id]);

        return $sesi;
    }

    public function test_admin_menambah_sesi_dari_web(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->from('/presensi/sesi')
            ->post('/presensi/sesi', $this->isian(['hari' => [6, 1, 3], 'keterangan' => '  Sholat dhuha  ']))
            ->assertRedirect('/presensi/sesi')
            ->assertInertiaFlash('toast', ['jenis' => 'success', 'pesan' => 'Sesi Sesi Pagi ditambahkan.']);

        $sesi = SesiPresensi::query()->sole();
        $this->assertSame(['siswa'], $sesi->kategori);
        $this->assertSame([1, 3, 6], $sesi->hari, 'hari disimpan urut');
        $this->assertSame('06:00:00', $sesi->jam_mulai);
        $this->assertSame('06:30:00', $sesi->batas_tepat_waktu);
        $this->assertSame('Sholat dhuha', $sesi->keterangan);
        $this->assertSame([$this->masjid->id], $sesi->gedung()->pluck('gedung.id')->all());
    }

    public function test_halaman_sesi_menampilkan_daftar_dan_pilihan_lokasi(): void
    {
        $this->sesi();
        Gedung::factory()->jenis(JenisGedung::Kantor)->create(['nama' => 'Kantor', 'poligon' => null]);

        $this->actingAs(User::factory()->pengelola()->create())->get('/presensi/sesi')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Presensi/Sesi')
                ->has('sesi.data', 1)
                ->where('sesi.data.0.nama', 'Subuh Berjamaah')
                ->where('sesi.data.0.jam_mulai', '04:15')
                ->where('sesi.data.0.hari_label', 'Setiap hari')
                ->where('sesi.data.0.gedung.0.punya_area', true)
                ->has('opsiGedung', 2)
                ->where('opsiGedung', fn ($opsi) => collect($opsi)->firstWhere('label', 'Kantor')['punya_area'] === false)
                ->has('sekarang.label'));
    }

    public function test_admin_mengubah_dan_menghapus_sesi(): void
    {
        $sesi = $this->sesi();
        $asrama = $this->gedungAsrama('L');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->from('/presensi/sesi')
            ->put("/presensi/sesi/{$sesi->id}", $this->isian([
                'nama' => 'Apel Malam Putra',
                'peruntukan' => 'L',
                'jam_mulai' => '21:00',
                'jam_selesai' => '21:30',
                'batas_tepat_waktu' => null,
                'gedung_ids' => [$asrama->id],
            ]))
            ->assertRedirect('/presensi/sesi')
            ->assertSessionHasNoErrors();

        $sesi->refresh();
        $this->assertSame('Apel Malam Putra', $sesi->nama);
        $this->assertSame('L', $sesi->peruntukan);
        $this->assertNull($sesi->batas_tepat_waktu);
        $this->assertSame([$asrama->id], $sesi->gedung()->pluck('gedung.id')->all());

        $this->from('/presensi/sesi')->delete("/presensi/sesi/{$sesi->id}")
            ->assertRedirect('/presensi/sesi')
            ->assertInertiaFlash('toast.jenis', 'success');

        $this->assertDatabaseCount('sesi_presensi', 0);
        $this->assertDatabaseCount('gedung_sesi_presensi', 0);
    }

    public function test_validasi_jam_dan_isian(): void
    {
        $this->masukSebagai(User::factory()->admin()->create());
        $kirim = fn (array $ubah) => $this->postJson('/api/v1/presensi/sesi', $this->isian($ubah));

        $kirim(['jam_mulai' => '07:00', 'jam_selesai' => '06:00'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['jam_selesai' => 'Jam tutup harus setelah jam buka']);
        $kirim(['batas_tepat_waktu' => '07:15'])->assertJsonValidationErrors('batas_tepat_waktu');
        $kirim(['batas_tepat_waktu' => '05:59'])->assertJsonValidationErrors('batas_tepat_waktu');
        $kirim(['jam_mulai' => '25:00'])->assertJsonValidationErrors('jam_mulai');
        $kirim(['kategori' => [], 'hari' => [], 'gedung_ids' => []])->assertJsonValidationErrors(['kategori', 'hari', 'gedung_ids']);
        $kirim(['kategori' => ['dosen']])->assertJsonValidationErrors('kategori.0');
        $kirim(['hari' => [0, 8]])->assertJsonValidationErrors(['hari.0', 'hari.1']);
        $kirim(['hari' => [3, 3]])->assertJsonValidationErrors('hari.0');
        $kirim(['gedung_ids' => [999999]])->assertJsonValidationErrors('gedung_ids.0');
        // Sesi pegawai tidak bisa dibuat di SiBoard.
        $kirim(['kategori' => ['guru', 'karyawan']])
            ->assertJsonValidationErrors(['kategori.0' => 'Sesi presensi SiBoard hanya untuk siswa asrama. Presensi guru & karyawan ada di aplikasi Presensi Pegawai.']);

        $this->assertDatabaseCount('sesi_presensi', 0);
    }

    public function test_jam_dari_klien_dinormalisasi(): void
    {
        $this->masukSebagai(User::factory()->admin()->create())
            ->postJson('/api/v1/presensi/sesi', $this->isian(['jam_mulai' => '6:00', 'jam_selesai' => '07:00:00', 'batas_tepat_waktu' => '06.30']))
            ->assertCreated()
            ->assertJsonPath('data.jam_mulai', '06:00')
            ->assertJsonPath('data.jam_selesai', '07:00')
            ->assertJsonPath('data.batas_tepat_waktu', '06:30');
    }

    public function test_sesi_aktif_yang_bentrok_ditolak(): void
    {
        $this->sesi(['nama' => 'Subuh Berjamaah', 'jam_mulai' => '04:15', 'jam_selesai' => '05:00']);
        $this->masukSebagai(User::factory()->admin()->create());

        $this->postJson('/api/v1/presensi/sesi', $this->isian(['nama' => 'Tahajud', 'jam_mulai' => '03:30', 'jam_selesai' => '04:30', 'batas_tepat_waktu' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['jam_mulai' => 'Bentrok dengan sesi "Subuh Berjamaah" (04.15–05.00, Setiap hari). Geser jamnya, ubah hari atau peruntukannya, atau nonaktifkan salah satu sesi.']);

        $this->assertDatabaseCount('sesi_presensi', 1);
    }

    public function test_sesi_yang_tidak_saling_meniadakan_boleh_disimpan(): void
    {
        $subuh = $this->sesi(['jam_mulai' => '04:15', 'jam_selesai' => '05:00', 'peruntukan' => 'L']);
        $this->masukSebagai(User::factory()->admin()->create());
        $simpan = fn (array $ubah) => $this->postJson('/api/v1/presensi/sesi', $this->isian(['batas_tepat_waktu' => null, ...$ubah]))->assertCreated();

        // Bersambung: tutup 05.00, berikutnya buka 05.00.
        $simpan(['nama' => 'Tadarus', 'jam_mulai' => '05:00', 'jam_selesai' => '05:30']);
        // Putra vs putri pada jam yang sama.
        $simpan(['nama' => 'Subuh Putri', 'jam_mulai' => '04:15', 'jam_selesai' => '05:00', 'peruntukan' => 'P']);
        // Hari berbeda.
        $subuh->update(['hari' => [1, 2, 3, 4, 5]]);
        $simpan(['nama' => 'Subuh Akhir Pekan', 'hari' => [6, 7], 'jam_mulai' => '04:30', 'jam_selesai' => '05:00', 'peruntukan' => 'L']);
        // Sesi nonaktif tidak diperiksa.
        $simpan(['nama' => 'Cadangan', 'jam_mulai' => '04:15', 'jam_selesai' => '05:00', 'is_active' => false]);

        // Mengubah sesi tanpa mengubah jam tidak bentrok dengan dirinya sendiri.
        $this->putJson("/api/v1/presensi/sesi/{$subuh->id}", $this->isian([
            'nama' => 'Subuh Putra', 'hari' => [1, 2, 3, 4, 5], 'jam_mulai' => '04:15', 'jam_selesai' => '05:00',
            'batas_tepat_waktu' => '04:30', 'peruntukan' => 'L',
        ]))->assertOk()->assertJsonPath('message', 'Sesi Subuh Putra diperbarui.');

        // Mengaktifkan sesi cadangan yang jamnya bentrok ditolak.
        $cadangan = SesiPresensi::query()->where('nama', 'Cadangan')->sole();
        $this->putJson("/api/v1/presensi/sesi/{$cadangan->id}", $this->isian([
            'nama' => 'Cadangan', 'jam_mulai' => '04:15', 'jam_selesai' => '05:00', 'batas_tepat_waktu' => null,
        ]))->assertJsonValidationErrors('jam_mulai');
    }

    public function test_api_daftar_sesi_dan_kode_respons(): void
    {
        $sesi = $this->sesi(['peruntukan' => 'P', 'hari' => [1, 2, 3, 4, 5, 6]]);
        $this->masukSebagai(User::factory()->pengelola()->create());

        $this->getJson('/api/v1/presensi/sesi')
            ->assertOk()
            ->assertJsonPath('data.0.id', $sesi->id)
            ->assertJsonPath('data.0.kategori_label', 'Siswa Asrama')
            ->assertJsonPath('data.0.peruntukan_label', 'Putri')
            ->assertJsonPath('data.0.hari_label', 'Senin–Sabtu')
            ->assertJsonPath('data.0.gedung.0.nama', 'Masjid Yayasan');

        $this->getJson('/api/v1/opsi/gedung-presensi')->assertOk()->assertJsonPath('data.0.punya_area', true);
        $this->deleteJson("/api/v1/presensi/sesi/{$sesi->id}")->assertOk()->assertJsonPath('message', 'Sesi Subuh Berjamaah dihapus.');
        $this->deleteJson("/api/v1/presensi/sesi/{$sesi->id}")->assertNotFound();
    }

    public function test_gedung_yang_menjadi_lokasi_sesi_tidak_bisa_dihapus(): void
    {
        $this->sesi(['nama' => 'Subuh Berjamaah']);

        $this->masukSebagai(User::factory()->admin()->create())
            ->deleteJson("/api/v1/gedung/{$this->masjid->id}")
            ->assertConflict()
            ->assertJsonPath('message', 'Gedung Masjid Yayasan masih menjadi lokasi sesi presensi: Subuh Berjamaah. Lepaskan dari sesi itu dulu.');

        $this->assertModelExists($this->masjid);
    }
}
