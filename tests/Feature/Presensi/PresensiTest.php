<?php

namespace Tests\Feature\Presensi;

use App\Enums\JenisGedung;
use App\Enums\Kehadiran;
use App\Enums\Role;
use App\Models\Gedung;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuatDataAsrama;
use Tests\TestCase;

/**
 * Presensi GPS (PLAN 4.3 & 4.12): P01 di dalam area diterima, P02 di luar ditolak, P03 di luar jam
 * ditolak, P05 semua atribut tersimpan. P04 (izin lokasi browser) diuji manual di HP.
 * Waktu acuan: Kamis, 26 November 2026, Asia/Jakarta.
 */
class PresensiTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase;

    private const LAT = -7.4245;

    private const LNG = 109.2302;

    private Gedung $masjid;

    private SesiPresensi $subuh;

    private User $siswa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->keJam('04:20');
        $this->masjid = Gedung::factory()->jenis(JenisGedung::Masjid)->denganArea(self::LAT, self::LNG)->create(['nama' => 'Masjid Yayasan']);
        $this->subuh = $this->sesi('Subuh Berjamaah');
        $this->siswa = $this->siswaDi($this->gedungAsrama('L'), 'L');
    }

    private function keJam(string $jam): void
    {
        $this->travelTo(CarbonImmutable::parse("2026-11-26 {$jam}", 'Asia/Jakarta'));
    }

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function sesi(string $nama, array $atribut = [], ?Gedung $gedung = null): SesiPresensi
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
        $sesi->gedung()->sync([($gedung ?? $this->masjid)->id]);

        return $sesi;
    }

    /**
     * @param  array<string, mixed>  $ubah
     * @return array<string, mixed>
     */
    private function kiriman(array $ubah = []): array
    {
        return [
            'sesi_presensi_id' => $this->subuh->id,
            'latitude' => self::LAT,
            'longitude' => self::LNG,
            'akurasi' => 8.5,
            'waktu_perangkat' => '2026-11-25T21:19:58.000Z',
            ...$ubah,
        ];
    }

    public function test_p01_p05_presensi_di_dalam_area_diterima_dan_semua_atribut_tersimpan(): void
    {
        $this->actingAs($this->siswa)
            ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Uji')
            ->from('/presensi')
            ->post('/presensi', $this->kiriman(['latitude' => -7.42451234567, 'longitude' => 109.23019876543]))
            ->assertRedirect('/presensi')
            ->assertInertiaFlash('toast', ['jenis' => 'success', 'pesan' => 'Presensi Subuh Berjamaah tercatat pukul 04.20 · Tepat waktu.']);

        $p = Presensi::query()->sole();
        $this->assertSame($this->siswa->id, $p->user_id);
        $this->assertSame($this->subuh->id, $p->sesi_presensi_id);
        $this->assertSame($this->masjid->id, $p->gedung_id);
        $this->assertSame('2026-11-26', $p->tanggal->format('Y-m-d'));
        $this->assertSame('2026-11-26 04:20:00', $p->waktu->format('Y-m-d H:i:s'), 'waktu server');
        $this->assertSame('2026-11-26 04:19:58', $p->waktu_perangkat?->format('Y-m-d H:i:s'), 'waktu perangkat (UTC → WIB)');
        $this->assertSame(-7.42451234567, $p->latitude, 'DOUBLE tanpa pembulatan');
        $this->assertSame(109.23019876543, $p->longitude);
        $this->assertSame(8.5, $p->akurasi);
        $this->assertSame(Kehadiran::TepatWaktu, $p->status);
        $this->assertSame('Mozilla/5.0 (Linux; Android 14) Uji', $p->user_agent);
        $this->assertTrue($this->siswa->punyaRiwayat());
    }

    public function test_api_presensi_dan_status_terlambat_atau_hadir(): void
    {
        $this->keJam('04:31');
        $this->masukSebagai($this->siswa)->postJson('/api/v1/presensi', $this->kiriman())
            ->assertCreated()
            ->assertJsonPath('message', 'Presensi Subuh Berjamaah tercatat pukul 04.31 · Terlambat.')
            ->assertJsonPath('data.status', 'terlambat')
            ->assertJsonPath('data.gedung.nama', 'Masjid Yayasan')
            ->assertJsonPath('data.sesi.nama', 'Subuh Berjamaah');

        $tanpaBatas = $this->sesi('Tadarus', ['jam_mulai' => '04:30', 'jam_selesai' => '06:00', 'batas_tepat_waktu' => null]);
        $this->postJson('/api/v1/presensi', $this->kiriman(['sesi_presensi_id' => $tanpaBatas->id]))
            ->assertCreated()
            ->assertJsonPath('data.status', 'hadir');
    }

    public function test_p02_presensi_di_luar_area_ditolak(): void
    {
        $this->masukSebagai($this->siswa)
            ->postJson('/api/v1/presensi', $this->kiriman(['latitude' => self::LAT + 0.0005]))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Anda berada di luar area presensi (Masjid Yayasan). Posisi Anda sekitar 33 m dari batas Masjid Yayasan. Pastikan GPS aktif dan Anda sudah berada di lokasi.');

        $this->actingAs($this->siswa)->from('/presensi')
            ->post('/presensi', $this->kiriman(['longitude' => self::LNG + 0.01]))
            ->assertRedirect('/presensi')
            ->assertInertiaFlash('toast.jenis', 'error');

        $this->assertDatabaseCount('presensi', 0);
    }

    public function test_p03_presensi_di_luar_jam_ditolak(): void
    {
        $this->masukSebagai($this->siswa);

        $this->keJam('04:14:59');
        $this->postJson('/api/v1/presensi', $this->kiriman())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Presensi Subuh Berjamaah hanya dibuka pukul 04.15–05.00.');

        $this->keJam('05:00:00');
        $this->postJson('/api/v1/presensi', $this->kiriman())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Presensi Subuh Berjamaah hanya dibuka pukul 04.15–05.00. Sesi hari ini sudah ditutup.');

        $this->assertDatabaseCount('presensi', 0);
    }

    public function test_presensi_ganda_ditolak(): void
    {
        $this->masukSebagai($this->siswa);
        $this->postJson('/api/v1/presensi', $this->kiriman())->assertCreated();

        $this->keJam('04:25');
        $this->postJson('/api/v1/presensi', $this->kiriman())
            ->assertConflict()
            ->assertJsonPath('message', 'Anda sudah presensi Subuh Berjamaah hari ini pukul 04.20.');

        $this->assertDatabaseCount('presensi', 1);
    }

    public function test_hanya_peserta_sesi_hari_ini_yang_boleh_presensi(): void
    {
        $kirim = fn (User $u, array $ubah = []) => $this->masukSebagai($u)->postJson('/api/v1/presensi', $this->kiriman($ubah));

        $kirim(User::factory()->guru()->create())
            ->assertForbidden()->assertJsonPath('message', 'Presensi di SiBoard khusus siswa asrama. Guru & karyawan presensi lewat aplikasi Presensi Pegawai.');
        $kirim($this->siswaDi($this->gedungAsrama('P'), 'P'), ['sesi_presensi_id' => $this->sesi('Apel Putra', ['peruntukan' => 'L'])->id])
            ->assertForbidden()->assertJsonPath('message', 'Sesi Apel Putra khusus siswa putra.');
        $kirim(User::factory()->siswa('L')->create())
            ->assertForbidden()->assertJsonPath('message', 'Anda belum ditempatkan di kamar asrama, jadi belum wajib presensi. Hubungi pengelola asrama.');
        $kirim($this->siswa, ['sesi_presensi_id' => $this->sesi('Jumat Bersih', ['hari' => [5]])->id])
            ->assertUnprocessable()->assertJsonPath('message', 'Tidak ada sesi Jumat Bersih hari ini (Jumat).');
        $kirim($this->siswa, ['sesi_presensi_id' => $this->sesi('Libur', ['is_active' => false])->id])
            ->assertForbidden();

        // Admin tanpa kategori presensi tidak punya menu presensi sama sekali.
        $kirim(User::factory()->admin()->create())->assertForbidden();

        $this->assertDatabaseCount('presensi', 0);
    }

    public function test_guru_dan_karyawan_tidak_presensi_di_siboard(): void
    {
        foreach ([User::factory()->guru()->create(), User::factory()->role(Role::Karyawan)->create(), User::factory()->musyrif()->create()] as $pegawai) {
            $this->assertNull($pegawai->kategori);
            $this->masukSebagai($pegawai)->getJson('/api/v1/presensi/hari-ini')->assertForbidden();
            $this->postJson('/api/v1/presensi', $this->kiriman())->assertForbidden();
        }

        $this->assertDatabaseCount('presensi', 0);
    }

    public function test_akurasi_dan_area_yang_belum_diatur(): void
    {
        $this->masukSebagai($this->siswa);

        config(['presensi.akurasi_maks_meter' => 50]);
        $this->postJson('/api/v1/presensi', $this->kiriman(['akurasi' => 80.4]))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Akurasi GPS ±80 m terlalu rendah (maksimal ±50 m). Pindah ke area terbuka lalu coba lagi.');

        $kantor = Gedung::factory()->jenis(JenisGedung::Kantor)->create(['poligon' => null]);
        $tanpaArea = $this->sesi('Piket', ['jam_mulai' => '04:00', 'jam_selesai' => '06:00', 'batas_tepat_waktu' => null], $kantor);
        $this->postJson('/api/v1/presensi', $this->kiriman(['sesi_presensi_id' => $tanpaArea->id]))
            ->assertConflict()
            ->assertJsonPath('message', 'Area presensi untuk sesi Piket belum diatur. Hubungi admin asrama.');

        // Gedung nonaktif tidak lagi menjadi area sah.
        $this->masjid->update(['is_active' => false]);
        $this->postJson('/api/v1/presensi', $this->kiriman())->assertConflict();

        $this->assertDatabaseCount('presensi', 0);
    }

    public function test_validasi_koordinat(): void
    {
        $this->masukSebagai($this->siswa)
            ->postJson('/api/v1/presensi', ['sesi_presensi_id' => 999999, 'latitude' => 91, 'longitude' => 'abc', 'akurasi' => -1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sesi_presensi_id', 'latitude', 'longitude', 'akurasi']);
    }

    public function test_halaman_presensi_menampilkan_kartu_sesi_dan_berubah_setelah_presensi(): void
    {
        $this->actingAs($this->siswa)->get('/presensi')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Presensi/Index')
                ->has('sesi', 1)
                ->where('sesi.0.nama', 'Subuh Berjamaah')
                ->where('sesi.0.keadaan', 'dibuka')
                ->where('sesi.0.status', 'belum')
                ->where('sesi.0.bisa_presensi', true)
                ->where('sesi.0.bisa_izin', true)
                ->has('sesi.0.area.0.poligon', 4)
                ->where('bisaIzin', true)
                ->where('belumDitempatkan', false)
                ->where('riwayat.bulan', '2026-11')
                ->has('sekarang.label'));

        $this->post('/presensi', $this->kiriman());

        $this->get('/presensi')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sesi.0.status', 'tepat_waktu')
            ->where('sesi.0.bisa_presensi', false)
            ->where('sesi.0.presensi.gedung', 'Masjid Yayasan')
            ->where('riwayat.ringkasan.hadir', 1));

        $this->get('/dasbor')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('dasbor.presensi.saya.0.status', 'tepat_waktu'));
    }

    public function test_sesi_dan_gedung_yang_punya_riwayat_tidak_bisa_dihapus(): void
    {
        $this->masukSebagai($this->siswa)->postJson('/api/v1/presensi', $this->kiriman())->assertCreated();
        $this->masukSebagai(User::factory()->admin()->create());

        $this->deleteJson("/api/v1/presensi/sesi/{$this->subuh->id}")
            ->assertConflict()
            ->assertJsonPath('message', 'Sesi Subuh Berjamaah sudah punya 1 catatan presensi. Nonaktifkan saja supaya riwayatnya tetap ada.');

        $this->subuh->gedung()->detach();
        $this->deleteJson("/api/v1/gedung/{$this->masjid->id}")
            ->assertConflict()
            ->assertJsonPath('message', 'Gedung Masjid Yayasan sudah tercatat di riwayat presensi. Nonaktifkan saja supaya riwayatnya tetap ada.');
    }
}
