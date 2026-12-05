<?php

namespace Tests\Feature\Presensi;

use App\Enums\JenisGedung;
use App\Enums\JenisIzin;
use App\Enums\Kehadiran;
use App\Enums\StatusIzin;
use App\Models\Gedung;
use App\Models\Izin;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Services\Presensi\CatatanKehadiran;
use App\Services\Presensi\StatusKehadiran;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatDataAsrama;
use Tests\TestCase;

/**
 * Aturan status kehadiran (PLAN 4.14 b & f): presensi GPS → izin/sakit → belum → alpa.
 * Waktu acuan: Kamis, 26 November 2026 pukul 08.00 (Subuh sudah lewat, Isya belum).
 */
class StatusKehadiranTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase;

    private Gedung $masjid;

    private SesiPresensi $subuh;

    private SesiPresensi $isya;

    private User $siswa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo($this->pada('26 08:00'));
        $this->masjid = Gedung::factory()->jenis(JenisGedung::Masjid)->denganArea()->create();
        $this->subuh = $this->sesi('Subuh', '04:15', '05:00', '04:30');
        $this->isya = $this->sesi('Isya', '19:10', '19:45', null);
        $this->siswa = $this->siswaDi($this->gedungAsrama('L'), 'L');
    }

    /** "26 04:15" → 2026-11-26 04:15 WIB */
    private function pada(string $hariJam): CarbonImmutable
    {
        return CarbonImmutable::parse("2026-11-{$hariJam}", 'Asia/Jakarta');
    }

    private function sesi(string $nama, string $mulai, string $selesai, ?string $batas): SesiPresensi
    {
        $sesi = SesiPresensi::query()->create([
            'nama' => $nama, 'kategori' => ['siswa'], 'hari' => [1, 2, 3, 4, 5, 6, 7],
            'jam_mulai' => $mulai, 'jam_selesai' => $selesai, 'batas_tepat_waktu' => $batas, 'is_active' => true,
        ]);
        $sesi->gedung()->sync([$this->masjid->id]);

        return $sesi;
    }

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function izin(JenisIzin $jenis, StatusIzin $status, string $mulai, string $rencanaKembali, array $atribut = []): Izin
    {
        return Izin::query()->create([
            'siswa_id' => $this->siswa->id,
            'jenis' => $jenis,
            'alasan' => 'uji',
            'mulai' => $this->pada($mulai),
            'rencana_kembali' => $this->pada($rencanaKembali),
            'status' => $status,
            'diajukan_oleh' => $this->siswa->id,
            ...$atribut,
        ]);
    }

    private function presensi(SesiPresensi $sesi, string $hariJam, Kehadiran $status): Presensi
    {
        $waktu = $this->pada($hariJam);

        return Presensi::query()->create([
            'user_id' => $this->siswa->id, 'sesi_presensi_id' => $sesi->id, 'gedung_id' => $this->masjid->id,
            'tanggal' => $waktu->format('Y-m-d'), 'waktu' => $waktu, 'latitude' => -7.4245, 'longitude' => 109.2302,
            'akurasi' => 10, 'status' => $status,
        ]);
    }

    /**
     * Status [Subuh, Isya] hari ini.
     *
     * @return list<string>
     */
    private function statusHariIni(): array
    {
        $hari = $this->pada('26 00:00');

        return array_map(
            fn (CatatanKehadiran $c) => $c->status->value,
            app(StatusKehadiran::class)->rentang($this->siswa, $hari, $hari),
        );
    }

    public function test_tanpa_presensi_dan_izin(): void
    {
        $this->assertSame(['alpa', 'belum'], $this->statusHariIni(), 'subuh sudah tutup, isya belum dibuka');
    }

    public function test_presensi_gps_didahulukan_dari_izin(): void
    {
        $this->presensi($this->subuh, '26 04:20', Kehadiran::TepatWaktu);
        $this->izin(JenisIzin::Sakit, StatusIzin::Disetujui, '26 03:00', '26 12:00');

        $this->assertSame(['tepat_waktu', 'belum'], $this->statusHariIni());
    }

    public function test_izin_sakit_disetujui_memaafkan_sesi_di_rentangnya(): void
    {
        $this->izin(JenisIzin::Sakit, StatusIzin::Disetujui, '26 03:00', '26 12:00');

        $this->assertSame(['sakit', 'belum'], $this->statusHariIni(), 'isya di luar rentang izin');
    }

    public function test_izin_sakit_yang_sudah_sembuh_sebelum_sesi_tidak_memaafkan(): void
    {
        $this->izin(JenisIzin::Sakit, StatusIzin::Kembali, '26 00:00', '26 12:00', ['kembali_at' => $this->pada('26 04:00')]);

        $this->assertSame(['alpa', 'belum'], $this->statusHariIni());
    }

    public function test_izin_keluar_baru_berlaku_setelah_benar_benar_keluar(): void
    {
        $izin = $this->izin(JenisIzin::Keluar, StatusIzin::Disetujui, '26 03:00', '26 10:00');
        $this->assertSame(['alpa', 'belum'], $this->statusHariIni(), 'disetujui tapi belum berangkat');

        $izin->update(['status' => StatusIzin::Keluar, 'keluar_at' => $this->pada('25 16:00')]);
        $this->assertSame(['izin', 'belum'], $this->statusHariIni());
    }

    public function test_kembali_lebih_awal_atau_terlambat_kembali(): void
    {
        $izin = $this->izin(JenisIzin::Pulang, StatusIzin::Kembali, '25 15:00', '26 10:00', [
            'keluar_at' => $this->pada('25 16:00'), 'kembali_at' => $this->pada('26 04:10'),
        ]);
        $this->assertSame(['alpa', 'belum'], $this->statusHariIni(), 'sudah kembali sebelum subuh dibuka');

        $izin->update(['kembali_at' => $this->pada('26 04:30')]);
        $this->assertSame(['izin', 'belum'], $this->statusHariIni(), 'kembali di tengah jendela subuh');

        // Masih di luar padahal rencana kembali 03.00: keterlambatan tidak dimaafkan.
        $izin->update(['status' => StatusIzin::Keluar, 'kembali_at' => null, 'rencana_kembali' => $this->pada('26 03:00')]);
        $this->assertSame(['alpa', 'belum'], $this->statusHariIni());
    }

    public function test_izin_yang_masih_diajukan_belum_memaafkan(): void
    {
        $this->izin(JenisIzin::Sakit, StatusIzin::Diajukan, '26 03:00', '26 12:00');
        $hari = $this->pada('26 00:00');

        [$subuh] = app(StatusKehadiran::class)->rentang($this->siswa, $hari, $hari);
        $this->assertSame(Kehadiran::Alpa, $subuh->status);
        $this->assertTrue($subuh->menungguIzin);

        // Disetujui belakangan (izin susulan) → alpa berubah menjadi sakit tanpa diubah manual.
        Izin::query()->update(['status' => StatusIzin::Disetujui]);
        $this->assertSame(['sakit', 'belum'], $this->statusHariIni());
    }

    public function test_ditolak_atau_dibatalkan_tidak_memaafkan(): void
    {
        $this->izin(JenisIzin::Sakit, StatusIzin::Ditolak, '26 03:00', '26 12:00');
        $this->izin(JenisIzin::Sakit, StatusIzin::Dibatalkan, '26 03:00', '26 12:00');

        $this->assertSame(['alpa', 'belum'], $this->statusHariIni());
    }

    public function test_riwayat_bulanan_dan_persentase(): void
    {
        // Menghuni kamar sejak 26 Oktober → 26 hari × 2 sesi = 52 sesi di November.
        $this->presensi($this->subuh, '25 04:20', Kehadiran::TepatWaktu);
        $this->presensi($this->subuh, '24 04:40', Kehadiran::Terlambat);
        $this->izin(JenisIzin::Sakit, StatusIzin::Kembali, '23 00:00', '24 00:00', ['kembali_at' => $this->pada('24 00:00')]);

        $this->masukSebagai($this->siswa)->getJson('/api/v1/presensi/riwayat?bulan=2026-11')
            ->assertOk()
            ->assertJsonPath('data.bulan', '2026-11')
            ->assertJsonPath('data.label', 'November 2026')
            ->assertJsonPath('data.sebelumnya', '2026-10')
            ->assertJsonPath('data.berikutnya', null)
            ->assertJsonCount(26, 'data.hari')
            ->assertJsonPath('data.hari.0.tanggal', '2026-11-26')
            ->assertJsonPath('data.hari.0.label', 'Kamis, 26 November')
            ->assertJsonPath('data.hari.1.sesi.0.status', 'tepat_waktu')
            ->assertJsonPath('data.hari.3.sesi.1.status', 'sakit')
            ->assertJsonPath('data.ringkasan.jumlah.tepat_waktu', 1)
            ->assertJsonPath('data.ringkasan.jumlah.terlambat', 1)
            ->assertJsonPath('data.ringkasan.jumlah.sakit', 2)
            ->assertJsonPath('data.ringkasan.jumlah.belum', 1)
            ->assertJsonPath('data.ringkasan.jumlah.alpa', 47)
            ->assertJsonPath('data.ringkasan.wajib', 51)
            // 2 hadir ÷ (51 wajib − 2 sakit) = 4,08%
            ->assertJsonPath('data.ringkasan.persen', 4.1);

        // Bulan di masa depan / format salah → bulan ini.
        $this->getJson('/api/v1/presensi/riwayat?bulan=2027-01')->assertJsonPath('data.bulan', '2026-11');
        $this->getJson('/api/v1/presensi/riwayat?bulan=kemarin')->assertJsonPath('data.bulan', '2026-11');

        // Oktober: baru menghuni sejak tanggal 26.
        $this->getJson('/api/v1/presensi/riwayat?bulan=2026-10')
            ->assertJsonPath('data.berikutnya', '2026-11')
            ->assertJsonCount(6, 'data.hari');
    }

    public function test_guru_tidak_punya_kewajiban_presensi_di_siboard(): void
    {
        $guru = User::factory()->guru()->create();
        $hari = $this->pada('26 00:00');

        $this->assertSame([], app(StatusKehadiran::class)->rentang($guru, $hari, $hari));
    }
}
