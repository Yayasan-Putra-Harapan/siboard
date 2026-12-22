<?php

namespace Tests\Feature\Presensi;

use App\Enums\JenisGedung;
use App\Enums\Kehadiran;
use App\Enums\StatusIzin;
use App\Models\Gedung;
use App\Models\Izin;
use App\Models\KoreksiKehadiran;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Services\Presensi\CatatanKehadiran;
use App\Services\Presensi\StatusKehadiran;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuatDataAsrama;
use Tests\TestCase;

/**
 * Operasional presensi (PLAN 4.14 d): hari libur, koreksi manual, pantau, rekap, izin sakit dari
 * kesehatan, dan batas izin susulan. Waktu acuan: Kamis, 26 November 2026 pukul 08.00 WIB.
 */
class OperasionalPresensiTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase;

    private Gedung $masjid;

    private Gedung $asrama;

    private SesiPresensi $subuh;

    private User $siswa;

    private User $musyrif;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo($this->pada('26 08:00'));
        $this->masjid = Gedung::factory()->jenis(JenisGedung::Masjid)->denganArea()->create(['nama' => 'Masjid']);
        $this->subuh = $this->sesi('Subuh', '04:15', '05:00');
        $this->asrama = $this->gedungAsrama('L');
        $this->siswa = $this->siswaDi($this->asrama, 'L');
        $this->musyrif = $this->musyrifUntuk($this->asrama);
    }

    private function pada(string $hariJam): CarbonImmutable
    {
        return CarbonImmutable::parse("2026-11-{$hariJam}", 'Asia/Jakarta');
    }

    /** @param  list<string>  $kategori */
    private function sesi(string $nama, string $mulai, string $selesai, array $kategori = ['siswa']): SesiPresensi
    {
        $sesi = SesiPresensi::query()->create([
            'nama' => $nama, 'kategori' => $kategori, 'hari' => [1, 2, 3, 4, 5, 6, 7],
            'jam_mulai' => $mulai, 'jam_selesai' => $selesai, 'batas_tepat_waktu' => null, 'is_active' => true,
        ]);
        $sesi->gedung()->sync([$this->masjid->id]);

        return $sesi;
    }

    /** @return list<string> status per sesi untuk tanggal itu */
    private function statusPada(User $u, string $hari): array
    {
        $t = $this->pada("{$hari} 00:00");

        return array_map(fn (CatatanKehadiran $c) => $c->status->value, app(StatusKehadiran::class)->rentang($u, $t, $t));
    }

    /** @return array<string, mixed> */
    private function koreksi(array $ubah = []): array
    {
        return ['user_id' => $this->siswa->id, 'sesi_presensi_id' => $this->subuh->id, 'tanggal' => '2026-11-26',
            'status' => 'hadir', 'alasan' => 'HP disita, hadir di masjid', ...$ubah];
    }

    /* ------------------------------------------------------------------ hari libur */

    public function test_hari_libur_membuat_sesi_tidak_wajib(): void
    {
        $this->masukSebagai(User::factory()->pengelola()->create());
        $this->postJson('/api/v1/presensi/hari-libur', ['mulai' => '2026-11-25', 'selesai' => '2026-11-24', 'keterangan' => 'x', 'kategori' => []])
            ->assertJsonValidationErrors(['selesai', 'kategori']);

        $id = $this->postJson('/api/v1/presensi/hari-libur', [
            'mulai' => '2026-11-25', 'selesai' => '2026-11-26', 'keterangan' => 'Libur yayasan', 'kategori' => ['siswa'],
        ])->assertCreated()->assertJsonPath('data.jumlah_hari', 2)->assertJsonPath('data.keadaan', 'berlangsung')->json('data.id');

        $this->assertSame([], $this->statusPada($this->siswa, '26'));
        $this->assertSame([], $this->statusPada($this->siswa, '25'));
        $this->assertSame(['alpa'], $this->statusPada($this->siswa, '24'));

        // Presensi pada hari libur ditolak dengan alasan yang jelas.
        $this->travelTo($this->pada('26 04:20'));
        $this->masukSebagai($this->siswa)->postJson('/api/v1/presensi', [
            'sesi_presensi_id' => $this->subuh->id, 'latitude' => -7.4245, 'longitude' => 109.2302,
        ])->assertUnprocessable()->assertJsonPath('message', 'Hari ini libur presensi (Libur yayasan).');

        $this->masukSebagai(User::factory()->admin()->create())->deleteJson("/api/v1/presensi/hari-libur/{$id}")->assertOk();
        $this->assertSame(['belum'], $this->statusPada($this->siswa, '26'));
    }

    /* ------------------------------------------------------------------ koreksi */

    public function test_musyrif_mengoreksi_siswa_binaan_dan_koreksi_mengalahkan_status_lain(): void
    {
        $this->assertSame(['alpa'], $this->statusPada($this->siswa, '26'));

        $this->actingAs($this->musyrif)->from('/presensi/pantau')
            ->put('/presensi/koreksi', $this->koreksi())
            ->assertRedirect('/presensi/pantau')
            ->assertInertiaFlash('toast.jenis', 'success');

        $k = KoreksiKehadiran::query()->sole();
        $this->assertSame(Kehadiran::Hadir, $k->status);
        $this->assertSame($this->musyrif->id, $k->dicatat_oleh);
        $this->assertSame(['hadir'], $this->statusPada($this->siswa, '26'));
        $this->assertDatabaseCount('presensi', 0); // koreksi tidak masuk data GPS

        // Koreksi kedua mengganti (bukan menambah) dan menang atas presensi GPS.
        Presensi::query()->create([
            'user_id' => $this->siswa->id, 'sesi_presensi_id' => $this->subuh->id, 'gedung_id' => $this->masjid->id,
            'tanggal' => '2026-11-26', 'waktu' => $this->pada('26 04:20'), 'latitude' => -7.4245, 'longitude' => 109.2302, 'status' => 'hadir',
        ]);
        $this->masukSebagai($this->musyrif)->putJson('/api/v1/presensi/koreksi', $this->koreksi(['status' => 'alpa', 'alasan' => 'Titip absen terbukti']))
            ->assertOk()->assertJsonPath('data.status', 'alpa');
        $this->assertDatabaseCount('koreksi_kehadiran', 1);
        $this->assertSame(['alpa'], $this->statusPada($this->siswa, '26'));

        // Hapus koreksi → kembali dihitung otomatis (presensi GPS).
        $this->deleteJson('/api/v1/presensi/koreksi/'.KoreksiKehadiran::query()->sole()->id)->assertOk();
        $this->assertSame(['hadir'], $this->statusPada($this->siswa, '26'));
    }

    public function test_batas_dan_hak_koreksi(): void
    {
        $this->masukSebagai($this->musyrif);
        $kirim = fn (array $ubah) => $this->putJson('/api/v1/presensi/koreksi', $this->koreksi($ubah));

        $kirim(['alasan' => 'ok'])->assertJsonValidationErrors('alasan');
        $kirim(['status' => 'terlambat'])->assertJsonValidationErrors('status');
        $kirim(['tanggal' => '2026-11-27'])->assertUnprocessable();
        $kirim(['tanggal' => '2026-11-24'])->assertOk(); // H+2 masih boleh
        $kirim(['tanggal' => '2026-11-23'])->assertForbidden()->assertJsonPath('message', fn (string $m) => str_contains($m, 'H+2'));

        $lain = $this->siswaDi($this->gedungAsrama('L'), 'L');
        $kirim(['user_id' => $lain->id])->assertForbidden();

        $putri = $this->siswaDi($this->gedungAsrama('P'), 'P');
        $this->masukSebagai(User::factory()->pengelola()->create());
        $kirim(['tanggal' => '2026-11-01'])->assertOk(); // pengelola tanpa batas
        $kirim(['user_id' => $putri->id, 'sesi_presensi_id' => $this->sesi('Apel Putra', '21:00', '21:30')->id])
            ->assertUnprocessable(); // sesi belum dibuka hari ini

        // Kehadiran guru & karyawan tidak dicatat di SiBoard (aplikasi Presensi Pegawai).
        $kirim(['user_id' => User::factory()->guru()->create()->id])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Hanya kehadiran siswa asrama yang dicatat di SiBoard.');
    }

    /* ------------------------------------------------------------------ pantau */

    public function test_pantau_menampilkan_siswa_binaan_dan_ringkasan(): void
    {
        $siswa2 = $this->siswaDi($this->asrama, 'L');
        $this->siswaDi($this->gedungAsrama('L'), 'L'); // gedung lain, tidak terlihat musyrif ini
        Presensi::query()->create([
            'user_id' => $siswa2->id, 'sesi_presensi_id' => $this->subuh->id, 'gedung_id' => $this->masjid->id,
            'tanggal' => '2026-11-26', 'waktu' => $this->pada('26 04:20'), 'latitude' => -7.4245, 'longitude' => 109.2302, 'status' => 'hadir',
        ]);

        $this->actingAs($this->musyrif)->get('/presensi/pantau')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Presensi/Pantau')
                ->where('pantau.tanggal', '2026-11-26')
                ->where('pantau.sesi.nama', 'Subuh')
                ->where('pantau.ringkasan.total', 2)
                ->where('pantau.ringkasan.jumlah.alpa', 1)
                ->where('pantau.ringkasan.jumlah.hadir', 1)
                ->where('pantau.peserta.0.user.id', $this->siswa->id) // alpa di atas
                ->where('pantau.boleh_koreksi', true));

        $this->masukSebagai($this->musyrif)->getJson('/api/v1/presensi/pantau?tanggal=2026-11-20')
            ->assertOk()->assertJsonPath('data.tanggal', '2026-11-20')->assertJsonPath('data.boleh_koreksi', false);
        $this->getJson('/api/v1/presensi/pantau?tanggal=2027-01-01')->assertJsonPath('data.tanggal', '2026-11-26');
    }

    /* ------------------------------------------------------------------ rekap */

    public function test_rekap_dan_ekspor_csv(): void
    {
        // Menghuni sejak 26 Oktober: 1–26 November = 26 sesi subuh.
        Presensi::query()->create([
            'user_id' => $this->siswa->id, 'sesi_presensi_id' => $this->subuh->id, 'gedung_id' => $this->masjid->id,
            'tanggal' => '2026-11-25', 'waktu' => $this->pada('25 04:20'), 'latitude' => -7.4245, 'longitude' => 109.2302, 'status' => 'hadir',
        ]);
        KoreksiKehadiran::query()->create([
            'user_id' => $this->siswa->id, 'sesi_presensi_id' => $this->subuh->id, 'tanggal' => '2026-11-24',
            'status' => Kehadiran::Sakit, 'alasan' => 'Demam', 'dicatat_oleh' => $this->musyrif->id,
        ]);

        $this->masukSebagai($this->musyrif)->getJson('/api/v1/presensi/rekap?dari=2026-11-01&sampai=2026-11-26')
            ->assertOk()
            ->assertJsonPath('data.filter.dari', '2026-11-01')
            ->assertJsonCount(1, 'data.baris')
            ->assertJsonPath('data.baris.0.wajib', 26)
            ->assertJsonPath('data.baris.0.jumlah.hadir', 1)
            ->assertJsonPath('data.baris.0.jumlah.sakit', 1)
            ->assertJsonPath('data.baris.0.jumlah.alpa', 24)
            ->assertJsonPath('data.baris.0.manual', 1)
            ->assertJsonPath('data.baris.0.persen', 4)
            ->assertJsonCount(24, 'data.baris.0.alpa');

        // Rentang > 31 hari dipotong; sampai di masa depan → hari ini.
        $this->getJson('/api/v1/presensi/rekap?dari=2026-09-01&sampai=2027-01-01')
            ->assertJsonPath('data.filter.sampai', '2026-11-26')
            ->assertJsonPath('data.filter.dari', '2026-10-27');
        // Rekap hanya siswa asrama; parameter kategori lama diabaikan.
        $this->getJson('/api/v1/presensi/rekap?kategori=guru')->assertOk()->assertJsonMissingPath('data.filter.kategori');

        $csv = $this->actingAs($this->musyrif)->get('/presensi/rekap/ekspor?dari=2026-11-01&sampai=2026-11-26')
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=rekap-presensi-siswa-2026-11-01-2026-11-26.csv')
            ->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString($this->siswa->name, $csv);
        $this->assertStringContainsString(';26;0;0;1;0;1;24;0;1;4;', $csv);
    }

    /* ------------------------------------------------------------------ kesehatan & izin */

    public function test_izin_sakit_dari_catatan_kesehatan(): void
    {
        $this->masukSebagai($this->musyrif);
        $isian = ['siswa_id' => $this->siswa->id, 'tanggal' => '2026-11-26T03:00', 'keluhan' => 'Demam tinggi', 'suhu' => 38.5];

        $this->postJson('/api/v1/kesehatan', [...$isian, 'status' => 'observasi', 'izin_sakit_sampai' => '2026-11-27T06:00'])
            ->assertJsonValidationErrors('izin_sakit_sampai');

        $id = $this->postJson('/api/v1/kesehatan', [...$isian, 'status' => 'istirahat', 'izin_sakit_sampai' => '2026-11-27T06:00'])
            ->assertCreated()
            ->assertJsonPath('data.izin_sakit.status', 'disetujui')
            ->json('data.id');

        $izin = Izin::query()->sole();
        $this->assertSame(StatusIzin::Disetujui, $izin->status);
        $this->assertSame($id, $izin->catatan_kesehatan_id);
        $this->assertSame(['sakit'], $this->statusPada($this->siswa, '26'));
        $this->assertSame(['sakit'], $this->statusPada($this->siswa, '27'));

        $this->putJson("/api/v1/kesehatan/{$id}", [...$isian, 'status' => 'sembuh'])->assertOk();
        $izin->refresh();
        $this->assertSame(StatusIzin::Kembali, $izin->status);
        $this->assertSame('2026-11-26 08:00', $izin->kembali_at?->format('Y-m-d H:i'));
        $this->assertSame(['sakit'], $this->statusPada($this->siswa, '26'), 'subuh hari ini tetap sakit');
        $this->assertSame(['belum'], $this->statusPada($this->siswa, '27'), 'besok kembali wajib');

        // Siswa yang masih punya izin lain tidak bisa diberi izin sakit baru.
        Izin::query()->create(['siswa_id' => $this->siswa->id, 'jenis' => 'keluar', 'alasan' => 'x', 'mulai' => now(),
            'rencana_kembali' => now()->addHour(), 'status' => StatusIzin::Diajukan, 'diajukan_oleh' => $this->siswa->id]);
        $this->postJson('/api/v1/kesehatan', [...$isian, 'status' => 'dirujuk', 'izin_sakit_sampai' => '2026-11-28T06:00'])
            ->assertJsonValidationErrors('izin_sakit_sampai');
        $this->assertDatabaseCount('catatan_kesehatan', 1); // catatan tidak tersimpan bila izinnya gagal
    }

    public function test_izin_susulan_paling_lambat_h_plus_dua(): void
    {
        Storage::fake('local');
        $kirim = fn (User $u, string $mulai, array $ubah = []) => $this->masukSebagai($u)->postJson('/api/v1/izin', [
            'jenis' => 'sakit', 'alasan' => 'Demam', 'tujuan' => 'UKS', 'mulai' => $mulai, 'rencana_kembali' => '2026-11-26T12:00',
            'bukti' => UploadedFile::fake()->image('b.jpg'), ...$ubah,
        ]);

        $kirim($this->siswa, '2026-11-23T20:00')->assertJsonValidationErrors(['mulai' => 'H+2']);
        $kirim($this->siswa, '2026-11-24T00:00')->assertCreated();
        Izin::query()->delete();
        $kirim(User::factory()->pengelola()->create(), '2026-11-10T00:00', ['siswa_id' => $this->siswa->id])->assertCreated();
    }

    public function test_dasbor_petugas_berisi_presensi_siswa_hari_ini(): void
    {
        $this->actingAs($this->musyrif)->get('/dasbor')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('dasbor.petugas.presensi_siswa', 1)
            ->where('dasbor.petugas.presensi_siswa.0.nama', 'Subuh')
            ->where('dasbor.petugas.presensi_siswa.0.total', 1)
            ->where('dasbor.petugas.presensi_siswa.0.jumlah.alpa', 1));
    }
}
