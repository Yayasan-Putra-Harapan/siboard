<?php

namespace Tests\Feature\Presensi;

use App\Enums\JenisGedung;
use App\Enums\JenisIzin;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuatDataAsrama;
use Tests\TestCase;

/**
 * Dispensasi massal, matriks harian rekap, dan API baca-saja Parent App.
 * Waktu acuan: Kamis, 26 November 2026 pukul 08.00 WIB.
 */
class DispensasiMatriksParentTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase;

    private Gedung $asrama;

    private Gedung $masjid;

    private SesiPresensi $subuh;

    private User $musyrif;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-11-26 08:00', 'Asia/Jakarta'));
        $this->masjid = Gedung::factory()->jenis(JenisGedung::Masjid)->denganArea()->create();
        $this->subuh = SesiPresensi::query()->create([
            'nama' => 'Subuh', 'kategori' => ['siswa'], 'hari' => [1, 2, 3, 4, 5, 6, 7],
            'jam_mulai' => '04:15', 'jam_selesai' => '05:00', 'is_active' => true,
        ]);
        $this->subuh->gedung()->sync([$this->masjid->id]);
        $this->asrama = $this->gedungAsrama('L');
        $this->musyrif = $this->musyrifUntuk($this->asrama);
    }

    /** @return list<string> */
    private function statusHari(User $siswa, string $tanggal): array
    {
        $t = CarbonImmutable::parse($tanggal, 'Asia/Jakarta');

        return array_map(fn (CatatanKehadiran $c) => $c->status->value, app(StatusKehadiran::class)->rentang($siswa, $t, $t));
    }

    /** @return array<string, mixed> */
    private function dispensasi(array $siswaIds, array $ubah = []): array
    {
        return [
            'siswa_ids' => $siswaIds, 'alasan' => 'Lomba MTQ kabupaten', 'tujuan' => 'Pendopo Banyumas',
            'mulai' => '2026-11-27T03:00', 'rencana_kembali' => '2026-11-28T20:00',
            'bukti' => UploadedFile::fake()->image('surat-tugas.jpg'), ...$ubah,
        ];
    }

    /* ------------------------------------------------------------------ dispensasi */

    public function test_dispensasi_massal_untuk_banyak_siswa_dan_melewati_yang_sibuk(): void
    {
        [$a, $b, $sibuk] = [$this->siswaDi($this->asrama, 'L'), $this->siswaDi($this->asrama, 'L'), $this->siswaDi($this->asrama, 'L')];
        Izin::query()->create(['siswa_id' => $sibuk->id, 'jenis' => JenisIzin::Keluar, 'alasan' => 'x', 'mulai' => now(),
            'rencana_kembali' => now()->addHour(), 'status' => StatusIzin::Diajukan, 'diajukan_oleh' => $sibuk->id]);

        $this->actingAs($this->musyrif)->from('/asrama/izin')
            ->post('/asrama/izin/dispensasi', $this->dispensasi([$a->id, $b->id, $sibuk->id]))
            ->assertRedirect('/asrama/izin')
            ->assertInertiaFlash('toast', ['jenis' => 'success', 'pesan' => "Dispensasi \"Lomba MTQ kabupaten\" dicatat untuk 2 siswa. Dilewati karena masih punya izin berjalan: {$sibuk->name}."]);

        $izin = Izin::query()->where('jenis', JenisIzin::Dispensasi)->get();
        $this->assertCount(2, $izin);
        $this->assertCount(1, $izin->pluck('kelompok')->unique(), 'satu kode kelompok');
        $this->assertCount(1, $izin->pluck('bukti_path')->unique(), 'satu foto surat tugas');
        $this->assertTrue($izin->every(fn (Izin $i) => $i->status === StatusIzin::Disetujui && $i->diproses_oleh === $this->musyrif->id));
        Storage::disk('local')->assertExists((string) $izin->first()?->bukti_path);

        // Sesi selama kegiatan tercatat izin; sebelum kegiatan tetap wajib.
        $this->assertSame(['izin'], $this->statusHari($a, '2026-11-27'));
        $this->assertSame(['izin'], $this->statusHari($a, '2026-11-28'));
        $this->assertSame(['alpa'], $this->statusHari($a, '2026-11-26'));

        // Siswa batal ikut: petugas membatalkan dispensasinya, sesi kembali wajib.
        $punyaA = $izin->firstWhere('siswa_id', $a->id);
        $this->masukSebagai($this->musyrif)->getJson('/api/v1/izin?tab=aktif')
            ->assertJsonPath('data.0.aksi', ['batalkan', 'kembali']);
        $this->patchJson("/api/v1/izin/{$punyaA?->id}/batalkan")->assertOk()->assertJsonPath('data.status', 'dibatalkan');
        $this->assertSame(['belum'], $this->statusHari($a, '2026-11-27'));
    }

    public function test_aturan_dispensasi(): void
    {
        $binaan = $this->siswaDi($this->asrama, 'L');
        $luar = $this->siswaDi($this->gedungAsrama('L'), 'L');

        $this->masukSebagai($this->musyrif);
        $this->postJson('/api/v1/izin/dispensasi', $this->dispensasi([]))->assertJsonValidationErrors('siswa_ids');
        $this->postJson('/api/v1/izin/dispensasi', $this->dispensasi([$binaan->id], ['bukti' => null]))
            ->assertJsonValidationErrors(['bukti' => 'surat tugas']);
        $this->postJson('/api/v1/izin/dispensasi', $this->dispensasi([$binaan->id], ['mulai' => '2026-11-20T08:00']))
            ->assertJsonValidationErrors('mulai');
        $this->postJson('/api/v1/izin/dispensasi', $this->dispensasi([$binaan->id, $luar->id]))->assertForbidden();
        $this->postJson('/api/v1/izin/dispensasi', $this->dispensasi([$binaan->id]))
            ->assertCreated()->assertJsonCount(1, 'data')->assertJsonPath('data.0.jenis', 'dispensasi');

        // Siswa tidak bisa membuat dispensasi, baik lewat form massal maupun form izin biasa.
        $this->masukSebagai($luar);
        $this->postJson('/api/v1/izin/dispensasi', $this->dispensasi([$luar->id]))->assertForbidden();
        $this->postJson('/api/v1/izin', [...$this->dispensasi([]), 'jenis' => 'dispensasi', 'siswa_ids' => null])
            ->assertJsonValidationErrors('jenis');

        // Dispensasi selesai lebih awal: "Tandai selesai" langsung dari disetujui (tanpa tahap keluar).
        $izin = Izin::query()->where('siswa_id', $binaan->id)->sole();
        $this->masukSebagai($this->musyrif)->patchJson("/api/v1/izin/{$izin->id}/kembali")->assertOk()->assertJsonPath('data.status', 'kembali');
        $this->patchJson("/api/v1/izin/{$izin->id}/keluar")->assertJsonValidationErrors('aksi');
    }

    /* ------------------------------------------------------------------ matriks harian */

    public function test_rekap_berisi_matriks_harian(): void
    {
        $siswa = $this->siswaDi($this->asrama, 'L');
        Presensi::query()->create([
            'user_id' => $siswa->id, 'sesi_presensi_id' => $this->subuh->id, 'gedung_id' => $this->masjid->id,
            'tanggal' => '2026-11-25', 'waktu' => '2026-11-25 04:20:00', 'latitude' => -7.4245, 'longitude' => 109.2302, 'status' => 'hadir',
        ]);

        $this->masukSebagai($this->musyrif)->getJson('/api/v1/presensi/rekap?dari=2026-11-20&sampai=2026-11-26')
            ->assertOk()
            ->assertJsonCount(7, 'data.tanggal')
            ->assertJsonPath('data.tanggal.0', ['tanggal' => '2026-11-20', 'tgl' => '20', 'hari' => 'Jum', 'akhir_pekan' => false])
            ->assertJsonPath('data.tanggal.1.akhir_pekan', true)
            ->assertJsonPath("data.sesi.{$this->subuh->id}", 'Subuh')
            ->assertJsonPath('data.baris.0.harian.2026-11-25', [['s' => $this->subuh->id, 'k' => 'hadir', 'm' => false]])
            ->assertJsonPath('data.baris.0.harian.2026-11-24.0.k', 'alpa');
    }

    /* ------------------------------------------------------------------ Parent App */

    public function test_api_parent_app_dengan_token_integrasi(): void
    {
        $siswa = $this->siswaDi($this->asrama, 'L');
        $siswa->forceFill(['master_siswa_id' => 9001])->save();
        Presensi::query()->create([
            'user_id' => $siswa->id, 'sesi_presensi_id' => $this->subuh->id, 'gedung_id' => $this->masjid->id,
            'tanggal' => '2026-11-26', 'waktu' => '2026-11-26 04:20:00', 'latitude' => -7.4245, 'longitude' => 109.2302,
            'akurasi' => 8, 'status' => 'hadir', 'user_agent' => 'Android',
        ]);
        $url = "/api/v1/integrasi/presensi?nisn={$siswa->nomor_induk}";

        config(['integrasi.parent_app.token' => []]);
        $this->getJson($url)->assertStatus(503);

        config(['integrasi.parent_app.token' => ['token-lama', 'token-parent-app']]);
        $this->getJson($url)->assertUnauthorized();
        $this->withToken('salah')->getJson($url)->assertUnauthorized();

        // Token akun SiBoard (Sanctum) tidak berlaku di sini.
        $this->masukSebagai(User::factory()->admin()->create())->getJson($url)->assertUnauthorized();

        $json = $this->withToken('token-parent-app')->getJson($url)
            ->assertOk()
            ->assertJsonPath('data.siswa.nama', $siswa->name)
            ->assertJsonPath('data.siswa.master_siswa_id', 9001)
            ->assertJsonPath('data.siswa.asrama', $this->asrama->nama)
            ->assertJsonPath('data.hari_ini.0.sesi', 'Subuh')
            ->assertJsonPath('data.hari_ini.0.status', 'hadir')
            ->assertJsonPath('data.riwayat.bulan', '2026-11')
            ->assertJsonPath('data.riwayat.ringkasan.hadir', 1)
            ->getContent();

        foreach (['latitude', 'longitude', 'akurasi', 'poligon', 'user_agent', '109.2302'] as $rahasia) {
            $this->assertStringNotContainsString($rahasia, (string) $json, "{$rahasia} tidak boleh dikirim ke Parent App");
        }

        $this->withToken('token-lama')->getJson('/api/v1/integrasi/presensi?master_siswa_id=9001&bulan=2026-10')
            ->assertOk()->assertJsonPath('data.riwayat.bulan', '2026-10');
        $this->withToken('token-lama')->getJson('/api/v1/integrasi/presensi?nisn=0000')->assertNotFound();
        $this->withToken('token-lama')->getJson('/api/v1/integrasi/presensi')->assertJsonValidationErrors(['nisn', 'master_siswa_id']);
    }
}
