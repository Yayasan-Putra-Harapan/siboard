<?php

namespace Tests\Feature\MasterData;

use App\Enums\JenisGedung;
use App\Models\Gedung;
use App\Models\RiwayatSinkronisasi;
use App\Models\User;
use App\Services\MasterData\Sinkronisasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatDataAsrama;
use Tests\Concerns\TiruMasterData;
use Tests\TestCase;

class SinkronisasiGedungTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase, TiruMasterData;

    private function sinkron(): RiwayatSinkronisasi
    {
        return app(Sinkronisasi::class)->jalankan(['gedung'], 'perintah');
    }

    public function test_bangunan_master_menjadi_gedung_dengan_jenis_awal_sesuai_unit(): void
    {
        $this->tiruDaftarMaster(bangunan: [
            $this->bangunanMaster(7, 'GDG-ASR-PA', 'BOARDING', 'Kompleks Asrama Putra (Thoriq bin Ziyad)'),
            $this->bangunanMaster(6, 'GDG-SMA', 'SMA', 'Gedung Sains & Humaniora SMA'),
        ]);

        $this->sinkron();

        $asrama = Gedung::query()->where('master_bangunan_id', 7)->sole();
        $this->assertSame('GDG-ASR-PA', $asrama->kode);
        $this->assertSame('Kompleks Asrama Putra (Thoriq bin Ziyad)', $asrama->nama);
        $this->assertSame(JenisGedung::Asrama, $asrama->jenis);
        $this->assertTrue($asrama->is_active);
        $this->assertNull($asrama->poligon, 'Bangunan tanpa area di Master Data belum punya poligon.');
        $this->assertFalse($asrama->area_dari_master);

        $this->assertSame(JenisGedung::Sekolah, Gedung::query()->where('master_bangunan_id', 6)->sole()->jenis);
    }

    public function test_gedung_lokal_dengan_kode_sama_ditautkan_dan_data_siboard_dipertahankan(): void
    {
        $lokal = Gedung::factory()->asrama('L')->denganArea()->create(['kode' => 'GDG-ASR-PA', 'nama' => 'Asrama Putra']);
        $musyrif = $this->musyrifUntuk($lokal);
        $this->tiruDaftarMaster(bangunan: [$this->bangunanMaster(7, 'GDG-ASR-PA', nama: 'Kompleks Asrama Putra')]);

        $this->sinkron();

        $lokal->refresh();
        $this->assertSame(1, Gedung::query()->count());
        $this->assertSame(7, $lokal->master_bangunan_id);
        $this->assertSame('Kompleks Asrama Putra', $lokal->nama);
        $this->assertSame('L', $lokal->peruntukan);
        $this->assertCount(4, $lokal->poligon ?? []);
        $this->assertTrue($lokal->musyrif()->whereKey($musyrif->id)->exists());
    }

    public function test_bangunan_yang_hilang_menonaktifkan_gedung_tanpa_menghapus_kamar(): void
    {
        $hilang = Gedung::factory()->create(['master_bangunan_id' => 8, 'kode' => 'GDG-ASR-PI']);
        $this->kamarDi($hilang);
        $lokal = Gedung::factory()->create(['kode' => 'MSJ']);
        $this->tiruDaftarMaster(bangunan: [$this->bangunanMaster(7, 'GDG-ASR-PA')]);

        $this->sinkron();

        $this->assertFalse($hilang->fresh()?->is_active);
        $this->assertSame(1, $hilang->kamar()->count());
        $this->assertTrue($lokal->fresh()?->is_active, 'Gedung lokal tidak tersentuh.');
    }

    public function test_gedung_yang_dinonaktifkan_pengelola_tidak_diaktifkan_ulang(): void
    {
        $gedung = Gedung::factory()->create(['master_bangunan_id' => 7, 'kode' => 'GDG-ASR-PA', 'is_active' => false]);
        $this->tiruDaftarMaster(bangunan: [$this->bangunanMaster(7, 'GDG-ASR-PA')]);

        $this->sinkron();

        $this->assertFalse($gedung->fresh()?->is_active);
    }

    public function test_unit_di_luar_cakupan_gedung_dilewati(): void
    {
        config(['master_data.cakupan.unit_gedung' => ['BOARDING']]);
        $this->tiruDaftarMaster(bangunan: [
            $this->bangunanMaster(7, 'GDG-ASR-PA'),
            $this->bangunanMaster(1, 'GDG-PG', 'PG'),
        ]);

        $this->sinkron();

        $this->assertSame(['GDG-ASR-PA'], Gedung::query()->pluck('kode')->all());
    }

    public function test_area_bangunan_master_menjadi_poligon_gedung_dan_tidak_bisa_diubah_di_siboard(): void
    {
        $this->tiruDaftarMaster(bangunan: [
            $this->bangunanMaster(7, 'GDG-ASR-PA', lokasi: [
                'latitude' => -7.4245, 'longitude' => 109.2302, 'area' => $this->areaGeoJson(-7.4245, 109.2302),
            ]),
        ]);

        $riwayat = $this->sinkron();

        $gedung = Gedung::query()->where('master_bangunan_id', 7)->sole();
        $this->assertTrue($gedung->area_dari_master);
        // GeoJSON [lng, lat] + titik penutup -> [lat, lng] tanpa titik penutup.
        $this->assertEqualsWithDelta([
            [-7.4247, 109.23], [-7.4247, 109.2304], [-7.4243, 109.2304], [-7.4243, 109.23],
        ], $gedung->poligon, 1e-9);
        $this->assertSame([], $riwayat->ringkasan['gedung']['konflik'] ?? null);

        $this->masukSebagai(User::factory()->pengelola()->create());
        $this->getJson("/api/v1/gedung/{$gedung->id}")
            ->assertJsonPath('data.area_dari_master', true)
            ->assertJsonPath('data.master_area_url', rtrim((string) config('master_data.web_url'), '/').'/bangunan/7/area');
        $this->putJson("/api/v1/gedung/{$gedung->id}/area", ['poligon' => []])->assertConflict();
        $this->assertCount(4, $gedung->fresh()->poligon ?? []);
    }

    public function test_area_master_menggantikan_area_yang_digambar_di_siboard(): void
    {
        $gedung = Gedung::factory()->denganArea(-7.0, 110.0)->create(['master_bangunan_id' => 7, 'kode' => 'GDG-ASR-PA']);
        $this->tiruDaftarMaster(bangunan: [
            $this->bangunanMaster(7, 'GDG-ASR-PA', lokasi: ['area' => $this->areaGeoJson(-7.4245, 109.2302)]),
        ]);

        $riwayat = $this->sinkron();

        $this->assertEqualsWithDelta(-7.4247, $gedung->fresh()->poligon[0][0] ?? null, 1e-9);
        $this->assertSame(1, $riwayat->ringkasan['gedung']['jumlah']['area_diperbarui'] ?? null);
        $this->assertStringContainsString('1 area diperbarui dari Master Data', (string) $riwayat->pesan);
    }

    public function test_bangunan_tanpa_area_di_master_mempertahankan_area_siboard(): void
    {
        $gedung = Gedung::factory()->denganArea()->create(['master_bangunan_id' => 7, 'kode' => 'GDG-ASR-PA']);
        $this->tiruDaftarMaster(bangunan: [$this->bangunanMaster(7, 'GDG-ASR-PA')]);

        $this->sinkron();

        $gedung->refresh();
        $this->assertCount(4, $gedung->poligon ?? []);
        $this->assertFalse($gedung->area_dari_master);

        // Masih bisa diubah di SiBoard sampai Master Data punya area.
        $this->masukSebagai(User::factory()->pengelola()->create())
            ->putJson("/api/v1/gedung/{$gedung->id}/area", ['poligon' => [[0, 0], [0, 1], [1, 1]]])
            ->assertOk()
            ->assertJsonPath('data.area_dari_master', false);
    }

    public function test_area_yang_dihapus_di_master_ikut_dihapus_di_siboard(): void
    {
        $this->tiruDaftarMaster(bangunan: [
            $this->bangunanMaster(7, 'GDG-ASR-PA', lokasi: ['area' => $this->areaGeoJson()]),
        ]);
        $this->sinkron();

        $this->tiruDaftarMaster(bangunan: [$this->bangunanMaster(7, 'GDG-ASR-PA')]);
        $this->sinkron();

        $gedung = Gedung::query()->where('master_bangunan_id', 7)->sole();
        $this->assertNull($gedung->poligon);
        $this->assertFalse($gedung->area_dari_master);
    }

    public function test_master_data_lama_tanpa_field_area_tidak_menyentuh_poligon(): void
    {
        $gedung = Gedung::factory()->denganArea()->create(['master_bangunan_id' => 7, 'kode' => 'GDG-ASR-PA']);
        $gedung->forceFill(['area_dari_master' => true])->save();
        $lama = $this->bangunanMaster(7, 'GDG-ASR-PA');
        unset($lama['latitude'], $lama['longitude'], $lama['area']);
        $lama['koordinat'] = '-7.4245, 109.2302';
        $this->tiruDaftarMaster(bangunan: [$lama]);

        $this->sinkron();

        $gedung->refresh();
        $this->assertCount(4, $gedung->poligon ?? []);
        $this->assertTrue($gedung->area_dari_master);
    }

    public function test_area_master_yang_tidak_valid_dicatat_sebagai_konflik(): void
    {
        $gedung = Gedung::factory()->denganArea()->create(['master_bangunan_id' => 7, 'kode' => 'GDG-ASR-PA']);
        $sebelum = $gedung->poligon;
        // "Dasi kupu-kupu": sisi saling memotong.
        $this->tiruDaftarMaster(bangunan: [$this->bangunanMaster(7, 'GDG-ASR-PA', lokasi: [
            'area' => ['type' => 'Polygon', 'coordinates' => [[[0, 0], [1, 1], [0, 1], [1, 0], [0, 0]]]],
        ])]);

        $riwayat = $this->sinkron();

        $this->assertEqualsWithDelta($sebelum, $gedung->fresh()->poligon, 1e-9);
        $this->assertStringContainsString('saling memotong', $riwayat->ringkasan['gedung']['konflik'][0] ?? '');
    }
}
