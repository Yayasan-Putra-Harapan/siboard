<?php

namespace Tests\Feature\Asrama;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatDataAsrama;
use Tests\TestCase;

class KamarPenghuniTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->masukSebagai(User::factory()->pengelola()->create());
    }

    public function test_siswa_ditempatkan_di_kamar(): void
    {
        $kamar = $this->kamarDi($this->gedungAsrama('L'));
        $siswa = User::factory()->siswa('L')->create();

        $this->postJson("/api/v1/kamar/{$kamar->id}/penghuni", [
            'user_id' => $siswa->id, 'no_kasur' => '2', 'tanggal_masuk' => now()->format('Y-m-d'),
        ])->assertCreated()->assertJsonPath('data.siswa.id', $siswa->id);

        $this->assertSame($kamar->id, $siswa->penempatanAktif?->kamar_id);

        $this->getJson("/api/v1/kamar/{$kamar->id}")
            ->assertJsonPath('data.terisi', 1)
            ->assertJsonCount(1, 'data.penghuni_aktif');
    }

    public function test_kamar_penuh_menolak_penghuni_baru(): void
    {
        $kamar = $this->kamarDi($this->gedungAsrama(), kapasitas: 1);
        $this->tempatkan(User::factory()->siswa()->create(), $kamar);

        $this->postJson("/api/v1/kamar/{$kamar->id}/penghuni", [
            'user_id' => User::factory()->siswa()->create()->id, 'tanggal_masuk' => now()->format('Y-m-d'),
        ])->assertJsonValidationErrors('kamar');
    }

    public function test_siswa_putri_tidak_bisa_ditempatkan_di_asrama_putra(): void
    {
        $kamar = $this->kamarDi($this->gedungAsrama('L'));

        $this->postJson("/api/v1/kamar/{$kamar->id}/penghuni", [
            'user_id' => User::factory()->siswa('P')->create()->id, 'tanggal_masuk' => now()->format('Y-m-d'),
        ])->assertJsonValidationErrors('user_id');
    }

    public function test_siswa_yang_masih_menghuni_kamar_tidak_bisa_ditempatkan_lagi(): void
    {
        $gedung = $this->gedungAsrama();
        $siswa = $this->siswaDi($gedung);
        $kamarLain = $this->kamarDi($gedung);

        $this->postJson("/api/v1/kamar/{$kamarLain->id}/penghuni", [
            'user_id' => $siswa->id, 'tanggal_masuk' => now()->format('Y-m-d'),
        ])->assertJsonValidationErrors('user_id');

        $this->assertSame(1, $siswa->penempatan()->count());
    }

    public function test_pindah_kamar_menutup_penempatan_lama_dan_membuka_yang_baru(): void
    {
        $gedung = $this->gedungAsrama('L');
        $asal = $this->kamarDi($gedung);
        $tujuan = $this->kamarDi($gedung);
        $siswa = User::factory()->siswa('L')->create();
        $penghuni = $this->tempatkan($siswa, $asal);
        $hariIni = now()->format('Y-m-d');

        $this->getJson("/api/v1/opsi/kamar-tersedia?kecuali={$asal->id}")
            ->assertJsonPath('data.0.value', (string) $tujuan->id);

        $this->patchJson("/api/v1/penghuni/{$penghuni->id}/pindah", [
            'kamar_tujuan_id' => $tujuan->id, 'tanggal' => $hariIni,
        ])->assertOk()->assertJsonPath('data.kamar_id', $tujuan->id);

        $this->assertSame($hariIni, $penghuni->fresh()?->tanggal_keluar?->format('Y-m-d'));
        $this->assertSame($tujuan->id, $siswa->fresh()?->penempatanAktif?->kamar_id);
        $this->assertSame(2, $siswa->penempatan()->count());
    }

    public function test_mengeluarkan_penghuni_mencatat_alasan(): void
    {
        $penghuni = $this->tempatkan(User::factory()->siswa()->create(), $this->kamarDi($this->gedungAsrama()));

        $this->patchJson("/api/v1/penghuni/{$penghuni->id}/keluar", [
            'tanggal_keluar' => now()->format('Y-m-d'), 'alasan_keluar' => 'Lulus',
        ])->assertOk();

        $this->assertSame('Lulus', $penghuni->fresh()?->alasan_keluar);
    }

    public function test_kapasitas_kamar_tidak_bisa_di_bawah_jumlah_penghuni(): void
    {
        $kamar = $this->kamarDi($this->gedungAsrama(), kapasitas: 4);
        $this->tempatkan(User::factory()->siswa()->create(), $kamar);
        $this->tempatkan(User::factory()->siswa()->create(), $kamar);

        $this->putJson("/api/v1/kamar/{$kamar->id}", [
            'gedung_id' => $kamar->gedung_id, 'nama' => $kamar->nama, 'kapasitas' => 1, 'is_active' => true,
        ])->assertJsonValidationErrors('kapasitas');
    }

    public function test_musyrif_tidak_bisa_mengubah_penempatan(): void
    {
        $gedung = $this->gedungAsrama();
        $kamar = $this->kamarDi($gedung);

        $this->masukSebagai($this->musyrifUntuk($gedung))->postJson("/api/v1/kamar/{$kamar->id}/penghuni", [
            'user_id' => User::factory()->siswa()->create()->id, 'tanggal_masuk' => now()->format('Y-m-d'),
        ])->assertForbidden();
    }
}
