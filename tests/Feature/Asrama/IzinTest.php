<?php

namespace Tests\Feature\Asrama;

use App\Enums\JenisIzin;
use App\Enums\StatusIzin;
use App\Models\Gedung;
use App\Models\Izin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuatDataAsrama;
use Tests\TestCase;

class IzinTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase;

    private Gedung $gedung;

    private User $siswa;

    private User $musyrif;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->gedung = $this->gedungAsrama('L');
        $this->siswa = $this->siswaDi($this->gedung);
        $this->musyrif = $this->musyrifUntuk($this->gedung);
    }

    /** @param array<string, mixed> $ubah */
    private function izin(StatusIzin $status, JenisIzin $jenis = JenisIzin::Keluar, array $ubah = []): Izin
    {
        return Izin::query()->create([
            'siswa_id' => $this->siswa->id, 'jenis' => $jenis, 'alasan' => 'Keperluan keluarga',
            'mulai' => now(), 'rencana_kembali' => now()->addHours(3),
            'status' => $status, 'diajukan_oleh' => $this->siswa->id, ...$ubah,
        ]);
    }

    /** Tujuan, penjemput, dan rentang waktu yang sah.
     *
     * @return array<string, string>
     */
    private function waktu(int $mulaiJam = 0, int $kembaliJam = 2): array
    {
        return [
            'tujuan' => 'Rumah',
            'penjemput' => 'Ayah',
            'mulai' => now()->addHours($mulaiJam)->format('Y-m-d\TH:i'),
            'rencana_kembali' => now()->addHours($kembaliJam)->format('Y-m-d\TH:i'),
        ];
    }

    private function foto(): UploadedFile
    {
        return UploadedFile::fake()->image('bukti.jpg', 600, 800);
    }

    public function test_foto_bukti_wajib_dan_harus_gambar(): void
    {
        $kirim = fn (array $ubah) => $this->postJson('/api/v1/izin', [
            'jenis' => 'sakit', 'alasan' => 'Demam', ...$this->waktu(), ...$ubah,
        ]);

        foreach ([$this->siswa, $this->musyrif] as $pengguna) {
            $this->masukSebagai($pengguna);
            $untuk = $pengguna->is($this->musyrif) ? ['siswa_id' => $this->siswa->id] : [];

            $kirim($untuk)->assertJsonValidationErrors(['bukti' => 'Foto bukti wajib dilampirkan.']);
            $kirim([...$untuk, 'bukti' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf')])
                ->assertJsonValidationErrors('bukti');
            $kirim([...$untuk, 'bukti' => UploadedFile::fake()->image('besar.jpg')->size(6000)])
                ->assertJsonValidationErrors(['bukti' => 'Ukuran foto bukti maksimal 5 MB.']);
        }

        $this->assertDatabaseCount('izin', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_bukti_tersimpan_privat_dan_hanya_bisa_dilihat_yang_berhak(): void
    {
        $url = $this->masukSebagai($this->siswa)->postJson('/api/v1/izin', [
            'jenis' => 'sakit', 'alasan' => 'Demam', ...$this->waktu(), 'bukti' => $this->foto(),
        ])->assertCreated()->json('data.bukti_url');

        $izin = Izin::query()->sole();
        Storage::disk('local')->assertExists((string) $izin->bukti_path);
        $this->assertStringStartsWith("/api/v1/izin/{$izin->id}/bukti?v=", (string) $url);

        foreach ([$this->siswa, $this->musyrif, User::factory()->admin()->create()] as $boleh) {
            $this->masukSebagai($boleh)->get((string) $url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        }

        $musyrifLain = $this->musyrifUntuk($this->gedungAsrama('L'));
        foreach ([$this->siswaDi($this->gedung), $musyrifLain, User::factory()->guru()->create()] as $ditolak) {
            $this->masukSebagai($ditolak)->getJson((string) $url)->assertForbidden();
        }
    }

    public function test_izin_menunggu_bisa_diubah_dan_foto_lama_dipertahankan(): void
    {
        Storage::disk('local')->put('izin-bukti/lama.jpg', 'x');
        $izin = $this->izin(StatusIzin::Diajukan, ubah: ['bukti_path' => 'izin-bukti/lama.jpg']);
        $this->masukSebagai($this->siswa);
        $isian = ['jenis' => 'pulang', 'alasan' => 'Acara keluarga', 'penjemput' => 'Ayah', ...$this->waktu(1, 30)];

        $this->postJson("/api/v1/izin/{$izin->id}", $isian)
            ->assertOk()
            ->assertJsonPath('message', 'Perubahan izin disimpan.')
            ->assertJsonPath('data.jenis', 'pulang')
            ->assertJsonPath('data.penjemput', 'Ayah')
            ->assertJsonPath('data.status', 'diajukan')
            ->assertJsonPath('data.bisa_ubah', true);
        $this->assertSame('izin-bukti/lama.jpg', $izin->refresh()->bukti_path);

        // Ganti foto; penjemput hanya disimpan untuk izin pulang.
        $this->postJson("/api/v1/izin/{$izin->id}", [...$isian, 'jenis' => 'sakit', 'bukti' => $this->foto()])
            ->assertOk()->assertJsonPath('data.penjemput', null);
        Storage::disk('local')->assertMissing('izin-bukti/lama.jpg');
        Storage::disk('local')->assertExists((string) $izin->refresh()->bukti_path);

        $this->postJson("/api/v1/izin/{$izin->id}", [...$isian, 'siswa_id' => $this->siswa->id])
            ->assertJsonValidationErrors('siswa_id');
    }

    public function test_izin_tanpa_foto_wajib_melampirkan_saat_diubah(): void
    {
        $izin = $this->izin(StatusIzin::Diajukan);

        $this->masukSebagai($this->musyrif)
            ->postJson("/api/v1/izin/{$izin->id}", ['jenis' => 'keluar', 'alasan' => 'x', ...$this->waktu()])
            ->assertJsonValidationErrors('bukti');
    }

    public function test_izin_yang_sudah_diproses_atau_milik_orang_lain_tidak_bisa_diubah(): void
    {
        $izin = $this->izin(StatusIzin::Disetujui, ubah: ['bukti_path' => 'izin-bukti/lama.jpg']);
        $isian = ['jenis' => 'keluar', 'alasan' => 'Diperpanjang', ...$this->waktu(0, 72), 'bukti' => $this->foto()];

        $this->masukSebagai($this->siswa)->postJson("/api/v1/izin/{$izin->id}", $isian)
            ->assertConflict()
            ->assertJsonPath('message', 'Izin tidak bisa diubah karena sudah berstatus Disetujui.');

        $izin->update(['status' => StatusIzin::Diajukan]);
        $this->masukSebagai($this->siswaDi($this->gedung))->postJson("/api/v1/izin/{$izin->id}", $isian)->assertForbidden();

        $this->assertSame('Keperluan keluarga', $izin->refresh()->alasan);
        $this->assertSame([], Storage::disk('local')->allFiles(), 'foto dari permintaan yang ditolak tidak tertinggal');
    }

    public function test_semua_isian_wajib(): void
    {
        $this->masukSebagai($this->siswa);

        $this->postJson('/api/v1/izin', [])
            ->assertJsonValidationErrors(['jenis', 'alasan', 'tujuan', 'mulai', 'rencana_kembali', 'bukti']);
        $this->postJson('/api/v1/izin', ['jenis' => 'pulang'])
            ->assertJsonValidationErrors(['penjemput' => 'Penjemput wajib diisi untuk izin pulang.']);
        $this->postJson('/api/v1/izin', ['jenis' => 'sakit'])->assertJsonMissingValidationErrors('penjemput');
    }

    public function test_siswa_mengajukan_izin_berstatus_diajukan(): void
    {
        $this->masukSebagai($this->siswa)->postJson('/api/v1/izin', [
            'jenis' => 'keluar', 'alasan' => 'Membeli buku', ...$this->waktu(), 'bukti' => $this->foto(),
        ])->assertCreated()
            ->assertJsonPath('data.status', 'diajukan')
            ->assertJsonPath('data.siswa.id', $this->siswa->id)
            ->assertJsonPath('data.aksi', ['batalkan']);
    }

    public function test_siswa_tidak_bisa_mengajukan_izin_untuk_orang_lain(): void
    {
        $lain = $this->siswaDi($this->gedung);

        $this->masukSebagai($this->siswa)->postJson('/api/v1/izin', [
            'siswa_id' => $lain->id, 'jenis' => 'keluar', 'alasan' => 'x', ...$this->waktu(),
        ])->assertJsonValidationErrors('siswa_id');
    }

    public function test_izin_baru_ditolak_selama_masih_ada_izin_berjalan(): void
    {
        $this->izin(StatusIzin::Keluar);

        $this->masukSebagai($this->siswa)->postJson('/api/v1/izin', [
            'jenis' => 'pulang', 'alasan' => 'x', ...$this->waktu(0, 24), 'bukti' => $this->foto(),
        ])->assertJsonValidationErrors('jenis');
    }

    public function test_izin_yang_dicatat_petugas_langsung_disetujui(): void
    {
        $this->masukSebagai($this->musyrif)->postJson('/api/v1/izin', [
            'siswa_id' => $this->siswa->id, 'jenis' => 'pulang', 'alasan' => 'Libur akhir pekan', ...$this->waktu(0, 48), 'bukti' => $this->foto(),
        ])->assertCreated()
            ->assertJsonPath('data.status', 'disetujui')
            ->assertJsonPath('data.diproses_oleh', $this->musyrif->name);
    }

    public function test_alur_lengkap_setujui_keluar_kembali(): void
    {
        $izin = $this->izin(StatusIzin::Diajukan);
        $this->masukSebagai($this->musyrif);

        $this->patchJson("/api/v1/izin/{$izin->id}/setujui")->assertOk()->assertJsonPath('data.aksi', ['keluar']);
        $this->patchJson("/api/v1/izin/{$izin->id}/keluar")->assertOk()->assertJsonPath('data.aksi', ['kembali']);
        $this->patchJson("/api/v1/izin/{$izin->id}/kembali")->assertOk()->assertJsonPath('data.status', 'kembali');

        $izin->refresh();
        $this->assertNotNull($izin->keluar_at);
        $this->assertNotNull($izin->kembali_at);
    }

    public function test_transisi_yang_tidak_sah_ditolak(): void
    {
        $izin = $this->izin(StatusIzin::Diajukan);

        // Belum disetujui, tidak bisa dicatat keluar.
        $this->masukSebagai($this->musyrif)->patchJson("/api/v1/izin/{$izin->id}/keluar")->assertJsonValidationErrors('aksi');
        // Siswa tidak bisa menyetujui izinnya sendiri.
        $this->masukSebagai($this->siswa)->patchJson("/api/v1/izin/{$izin->id}/setujui")->assertJsonValidationErrors('aksi');

        $this->assertSame(StatusIzin::Diajukan, $izin->fresh()?->status);
    }

    public function test_penolakan_wajib_disertai_alasan(): void
    {
        $izin = $this->izin(StatusIzin::Diajukan);
        $this->masukSebagai($this->musyrif);

        $this->patchJson("/api/v1/izin/{$izin->id}/tolak")->assertJsonValidationErrors('catatan');
        $this->patchJson("/api/v1/izin/{$izin->id}/tolak", ['catatan' => 'Bukan jadwal pulang'])
            ->assertOk()
            ->assertJsonPath('data.catatan_petugas', 'Bukan jadwal pulang');

        $this->assertSame(StatusIzin::Ditolak, $izin->fresh()?->status);
    }

    public function test_izin_sakit_selesai_tanpa_tahap_keluar(): void
    {
        $izin = $this->izin(StatusIzin::Disetujui, JenisIzin::Sakit);
        $this->masukSebagai($this->musyrif);

        $this->patchJson("/api/v1/izin/{$izin->id}/keluar")->assertJsonValidationErrors('aksi');
        $this->patchJson("/api/v1/izin/{$izin->id}/kembali")->assertOk();

        $this->assertSame(StatusIzin::Kembali, $izin->fresh()?->status);
    }

    public function test_siswa_bisa_membatalkan_pengajuannya(): void
    {
        $izin = $this->izin(StatusIzin::Diajukan);

        $this->masukSebagai($this->siswa)->patchJson("/api/v1/izin/{$izin->id}/batalkan")->assertOk();

        $this->assertSame(StatusIzin::Dibatalkan, $izin->fresh()?->status);
    }

    public function test_musyrif_gedung_lain_tidak_bisa_memproses(): void
    {
        $izin = $this->izin(StatusIzin::Diajukan);
        $musyrifLain = $this->musyrifUntuk($this->gedungAsrama('L'));

        $this->masukSebagai($musyrifLain)->patchJson("/api/v1/izin/{$izin->id}/setujui")->assertForbidden();
    }

    public function test_izin_yang_lewat_rencana_kembali_ditandai_terlambat(): void
    {
        $this->izin(StatusIzin::Keluar, ubah: ['mulai' => now()->subHours(5), 'rencana_kembali' => now()->subHour()]);

        $this->masukSebagai($this->musyrif)->getJson('/api/v1/izin?tab=terlambat')
            ->assertOk()
            ->assertJsonPath('jumlah.terlambat', 1)
            ->assertJsonPath('data.0.terlambat', true)
            ->assertJsonPath('data.0.aksi', ['kembali']);
    }

    public function test_waktu_dikirim_dalam_format_iso_8601_dengan_zona_waktu(): void
    {
        $this->izin(StatusIzin::Diajukan, ubah: ['mulai' => '2026-11-25 08:00:00', 'rencana_kembali' => '2026-11-25 11:00:00']);

        $this->masukSebagai($this->siswa)->getJson('/api/v1/izin')
            ->assertJsonPath('data.0.mulai', '2026-11-25T08:00:00+07:00');
    }
}
