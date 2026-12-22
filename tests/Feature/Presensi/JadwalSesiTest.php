<?php

namespace Tests\Feature\Presensi;

use App\Enums\JenisGedung;
use App\Enums\KeadaanSesi;
use App\Models\Gedung;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Services\Presensi\JadwalSesi;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuatDataAsrama;
use Tests\TestCase;

/**
 * Siapa wajib mengikuti sesi apa pada tanggal tertentu, dan keadaan jendelanya (PLAN 4.14 b).
 * Tanggal acuan: Kamis, 26 November 2026 (ISO hari ke-4), zona Asia/Jakarta.
 */
class JadwalSesiTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase;

    private Gedung $masjid;

    protected function setUp(): void
    {
        parent::setUp();

        // Penempatan kamar dari helper BuatDataAsrama dihitung dari "sekarang".
        $this->travelTo($this->pada('08:00'));
        $this->masjid = Gedung::factory()->jenis(JenisGedung::Masjid)->denganArea()->create();
    }

    private function pada(string $waktu): CarbonImmutable
    {
        return CarbonImmutable::parse("2026-11-26 {$waktu}", 'Asia/Jakarta');
    }

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function sesi(string $nama, array $atribut = []): SesiPresensi
    {
        $sesi = SesiPresensi::query()->create([
            'nama' => $nama,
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

    /**
     * @return list<string>
     */
    private function namaSesi(User $pengguna, ?CarbonImmutable $tanggal = null): array
    {
        return app(JadwalSesi::class)->untuk($pengguna, $tanggal ?? $this->pada('08:00'))->pluck('nama')->all();
    }

    public function test_sesi_siswa_mengikuti_kategori_hari_peruntukan_dan_status_aktif(): void
    {
        $this->sesi('Subuh');
        $this->sesi('Apel Putra', ['peruntukan' => 'L', 'jam_mulai' => '21:00', 'jam_selesai' => '21:30']);
        $this->sesi('Apel Putri', ['peruntukan' => 'P', 'jam_mulai' => '21:00', 'jam_selesai' => '21:30']);
        $this->sesi('Jumat Bersih', ['hari' => [5], 'jam_mulai' => '06:00', 'jam_selesai' => '07:00']);
        $this->sesi('Libur Panjang', ['is_active' => false, 'jam_mulai' => '08:00', 'jam_selesai' => '09:00']);

        $putra = $this->siswaDi($this->gedungAsrama('L'), 'L');
        $putri = $this->siswaDi($this->gedungAsrama('P'), 'P');

        $this->assertSame(['Subuh', 'Apel Putra'], $this->namaSesi($putra));
        $this->assertSame(['Subuh', 'Apel Putri'], $this->namaSesi($putri));
        $this->assertSame(['Subuh', 'Jumat Bersih', 'Apel Putra'], $this->namaSesi($putra, $this->pada('08:00')->addDay()), 'Jumat');

        // Pegawai tidak presensi di SiBoard (aplikasi Presensi Pegawai).
        $this->assertSame([], $this->namaSesi(User::factory()->guru()->create()));
        $this->assertSame([], $this->namaSesi(User::factory()->musyrif()->create()));
        $this->assertSame([], $this->namaSesi(User::factory()->admin()->create()), 'admin tanpa kategori presensi');
    }

    public function test_siswa_hanya_wajib_selama_menghuni_kamar(): void
    {
        $this->sesi('Subuh');
        $gedung = $this->gedungAsrama('L');

        $belumDitempatkan = User::factory()->siswa('L')->create();
        $this->assertSame([], $this->namaSesi($belumDitempatkan));

        $siswa = User::factory()->siswa('L')->create();
        $siswa->penempatan()->create([
            'kamar_id' => $this->kamarDi($gedung)->id,
            'tanggal_masuk' => '2026-11-26',
            'tanggal_keluar' => '2026-11-28',
        ]);

        $this->assertSame([], $this->namaSesi($siswa, $this->pada('08:00')->subDay()), 'sebelum tanggal masuk');
        $this->assertSame(['Subuh'], $this->namaSesi($siswa), 'sejak tanggal masuk');
        $this->assertSame(['Subuh'], $this->namaSesi($siswa, $this->pada('08:00')->addDay()));
        $this->assertSame([], $this->namaSesi($siswa, $this->pada('08:00')->addDays(2)), 'sejak tanggal keluar');
    }

    public function test_keadaan_jendela_dan_batas_tepat_waktu(): void
    {
        $sesi = $this->sesi('Subuh');

        $this->assertSame(KeadaanSesi::BelumDibuka, $sesi->keadaan($this->pada('04:14:59')));
        $this->assertSame(KeadaanSesi::Dibuka, $sesi->keadaan($this->pada('04:15:00')));
        $this->assertSame(KeadaanSesi::Dibuka, $sesi->keadaan($this->pada('04:59:59')));
        $this->assertSame(KeadaanSesi::Ditutup, $sesi->keadaan($this->pada('05:00:00')));

        $this->assertTrue($sesi->tepatWaktu($this->pada('04:30:59')), 'batas dibaca "sampai pukul 04.30"');
        $this->assertFalse($sesi->tepatWaktu($this->pada('04:31:00')));

        $tanpaBatas = $this->sesi('Pulang', ['jam_mulai' => '14:00', 'jam_selesai' => '16:00', 'batas_tepat_waktu' => null]);
        $this->assertTrue($tanpaBatas->tepatWaktu($this->pada('15:59:00')));

        $siswa = $this->siswaDi($this->gedungAsrama('L'), 'L');
        $jadwal = app(JadwalSesi::class);
        $this->assertSame(['Subuh'], $jadwal->dibukaUntuk($siswa, $this->pada('04:20'))->pluck('nama')->all());
        $this->assertSame([], $jadwal->dibukaUntuk($siswa, $this->pada('05:10'))->all());
    }

    public function test_jadwal_hari_ini_di_api_dan_dasbor(): void
    {
        $this->travelTo($this->pada('04:20'));
        $this->sesi('Subuh');
        $this->sesi('Isya', ['jam_mulai' => '19:10', 'jam_selesai' => '19:45', 'batas_tepat_waktu' => null]);
        $this->sesi('Tahajud', ['jam_mulai' => '03:00', 'jam_selesai' => '04:00', 'batas_tepat_waktu' => null]);
        $siswa = $this->siswaDi($this->gedungAsrama('L'), 'L');

        $this->masukSebagai($siswa)->getJson('/api/v1/presensi/hari-ini')
            ->assertOk()
            ->assertJsonPath('meta.tanggal', '2026-11-26')
            ->assertJsonPath('meta.zona_waktu', 'Asia/Jakarta')
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.nama', 'Tahajud')
            ->assertJsonPath('data.0.keadaan', 'ditutup')
            ->assertJsonPath('data.1.nama', 'Subuh')
            ->assertJsonPath('data.1.keadaan', 'dibuka')
            ->assertJsonPath('data.1.batas_tepat_waktu', '04:30')
            ->assertJsonPath('data.2.keadaan', 'belum_dibuka');

        $this->actingAs($siswa)->get('/dasbor')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('dasbor.presensi.saya', 3)
            ->where('dasbor.presensi.saya.1.keadaan_label', 'Sedang dibuka')
            ->where('dasbor.presensi.semua', null));

        $this->actingAs(User::factory()->admin()->create())->get('/dasbor')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('dasbor.presensi.saya', null)
            ->has('dasbor.presensi.semua', 3)
            ->where('dasbor.presensi.semua.0.nama', 'Tahajud')
            ->where('dasbor.presensi.semua.0.keadaan', 'ditutup'));

        // Guru tidak punya jadwal presensi di SiBoard.
        $this->actingAs(User::factory()->guru()->create())->get('/dasbor')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('dasbor.presensi.saya', null)
            ->where('dasbor.presensi.semua', null));
    }
}
