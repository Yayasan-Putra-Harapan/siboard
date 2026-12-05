<?php

namespace Tests\Feature\Asrama;

use App\Enums\Role;
use App\Enums\StatusKesehatan;
use App\Enums\StatusKunjungan;
use App\Enums\StatusPembinaan;
use App\Models\CatatanKesehatan;
use App\Models\Kunjungan;
use App\Models\Pelanggaran;
use App\Models\Pengumuman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatDataAsrama;
use Tests\TestCase;

class OperasionalAsramaTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase;

    public function test_pelanggaran_menyalin_poin_kategori_saat_dicatat(): void
    {
        $gedung = $this->gedungAsrama();
        $musyrif = $this->musyrifUntuk($gedung);
        $siswa = $this->siswaDi($gedung);
        $kategori = $this->kategoriPelanggaran(poin: 20);

        $this->masukSebagai($musyrif)->postJson('/api/v1/pelanggaran', [
            'siswa_id' => $siswa->id, 'kategori_pelanggaran_id' => $kategori->id, 'tanggal' => now()->format('Y-m-d'),
        ])->assertCreated()->assertJsonPath('data.poin', 20);

        // Mengubah poin kategori tidak mengubah pelanggaran yang sudah tercatat.
        $kategori->update(['poin' => 99]);

        $pelanggaran = Pelanggaran::query()->sole();
        $this->assertSame(20, $pelanggaran->poin);
        $this->assertSame(StatusPembinaan::Belum, $pelanggaran->status_pembinaan);

        $this->getJson('/api/v1/pelanggaran/poin-tertinggi')->assertJsonPath('data.0.total_poin', 20);
    }

    public function test_pembinaan_memperbarui_status_pelanggaran(): void
    {
        $gedung = $this->gedungAsrama();
        $musyrif = $this->musyrifUntuk($gedung);
        $siswa = $this->siswaDi($gedung);
        $pelanggaran = Pelanggaran::query()->create([
            'siswa_id' => $siswa->id, 'kategori_pelanggaran_id' => $this->kategoriPelanggaran()->id,
            'tanggal' => now()->format('Y-m-d'), 'poin' => 10, 'dicatat_oleh' => $musyrif->id,
        ]);

        $this->masukSebagai($musyrif)->postJson("/api/v1/pelanggaran/{$pelanggaran->id}/pembinaan", [
            'tanggal' => now()->format('Y-m-d'), 'tindakan' => 'Teguran lisan', 'status_pembinaan' => 'selesai',
        ])->assertCreated()
            ->assertJsonPath('data.status_pembinaan', 'selesai')
            ->assertJsonPath('data.pembinaan.0.tindakan', 'Teguran lisan');

        $this->assertSame(StatusPembinaan::Selesai, $pelanggaran->fresh()?->status_pembinaan);
    }

    public function test_siswa_melihat_pelanggarannya_sendiri_tapi_tidak_milik_teman(): void
    {
        $gedung = $this->gedungAsrama();
        $petugas = User::factory()->pengelola()->create();
        $siswa = $this->siswaDi($gedung);
        $teman = $this->siswaDi($gedung);
        $kategori = $this->kategoriPelanggaran();
        $buat = fn (User $s) => Pelanggaran::query()->create([
            'siswa_id' => $s->id, 'kategori_pelanggaran_id' => $kategori->id,
            'tanggal' => now()->format('Y-m-d'), 'poin' => 10, 'dicatat_oleh' => $petugas->id,
        ]);

        $this->masukSebagai($siswa)->getJson("/api/v1/pelanggaran/{$buat($siswa)->id}")
            ->assertOk()
            ->assertJsonPath('meta.boleh_membina', false)
            ->assertJsonPath('meta.total_poin_siswa', 10);
        $this->getJson("/api/v1/pelanggaran/{$buat($teman)->id}")->assertForbidden();
    }

    public function test_kunjungan_check_in_lalu_check_out(): void
    {
        $gedung = $this->gedungAsrama();
        $siswa = $this->siswaDi($gedung);
        $this->masukSebagai($this->musyrifUntuk($gedung));

        $id = $this->postJson('/api/v1/kunjungan', [
            'siswa_id' => $siswa->id, 'nama_pengunjung' => 'Bapak Slamet', 'hubungan' => 'Ayah',
            'jumlah_orang' => 2, 'jadwal' => now()->format('Y-m-d\TH:i'),
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/v1/kunjungan/{$id}/check-out")->assertJsonValidationErrors('aksi');
        $this->patchJson("/api/v1/kunjungan/{$id}/check-in")->assertOk()->assertJsonPath('data.status', 'berlangsung');
        $this->patchJson("/api/v1/kunjungan/{$id}/check-out")->assertOk();

        $kunjungan = Kunjungan::query()->findOrFail($id);
        $this->assertSame(StatusKunjungan::Selesai, $kunjungan->status);
        $this->assertNotNull($kunjungan->check_in_at);
        $this->assertNotNull($kunjungan->check_out_at);
    }

    public function test_catatan_kesehatan_dan_filter_belum_sembuh(): void
    {
        $gedung = $this->gedungAsrama();
        $siswa = $this->siswaDi($gedung);
        $this->masukSebagai($this->musyrifUntuk($gedung));

        $this->postJson('/api/v1/kesehatan', [
            'siswa_id' => $siswa->id, 'tanggal' => now()->subHour()->format('Y-m-d\TH:i'),
            'keluhan' => 'Demam', 'suhu' => 38.5, 'status' => 'istirahat',
        ])->assertCreated();

        $catatan = CatatanKesehatan::query()->sole();
        $this->getJson('/api/v1/kesehatan')->assertJsonCount(1, 'data');

        $this->putJson("/api/v1/kesehatan/{$catatan->id}", [
            'siswa_id' => $siswa->id, 'tanggal' => $catatan->tanggal->format('Y-m-d\TH:i'),
            'keluhan' => 'Demam', 'status' => 'sembuh',
        ])->assertOk();

        $this->assertSame(StatusKesehatan::Sembuh, $catatan->fresh()?->status);
        $this->getJson('/api/v1/kesehatan')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/kesehatan?status=semua')->assertJsonCount(1, 'data');
    }

    public function test_pengumuman_hanya_tampil_untuk_peran_sasaran_dan_bukan_draf(): void
    {
        $penulis = User::factory()->pengelola()->create();
        $dasar = ['isi' => '-', 'penulis_id' => $penulis->id, 'disematkan' => false];

        Pengumuman::query()->create([...$dasar, 'judul' => 'Untuk semua', 'target_role' => [], 'terbit_at' => now()->subMinute()]);
        Pengumuman::query()->create([...$dasar, 'judul' => 'Khusus siswa', 'target_role' => [Role::Siswa->value], 'terbit_at' => now()->subMinute()]);
        Pengumuman::query()->create([...$dasar, 'judul' => 'Draf', 'target_role' => [], 'terbit_at' => null]);

        $judulUntuk = fn (User $user): array => collect(
            $this->masukSebagai($user)->getJson('/api/v1/dasbor')->assertOk()->json('data.pengumuman'),
        )->pluck('judul')->sort()->values()->all();

        $this->assertSame(['Khusus siswa', 'Untuk semua'], $judulUntuk(User::factory()->siswa()->create()));
        $this->assertSame(['Untuk semua'], $judulUntuk(User::factory()->guru()->create()));
    }

    public function test_dasbor_petugas_menghitung_hunian_wilayahnya(): void
    {
        $gedung = $this->gedungAsrama();
        $musyrif = $this->musyrifUntuk($gedung);
        $this->siswaDi($gedung);
        $this->siswaDi($this->gedungAsrama()); // gedung lain, tidak dihitung

        $this->masukSebagai($musyrif)->getJson('/api/v1/dasbor')
            ->assertJsonPath('data.petugas.hunian.terisi', 1)
            ->assertJsonPath('data.siswa', null);
    }
}
