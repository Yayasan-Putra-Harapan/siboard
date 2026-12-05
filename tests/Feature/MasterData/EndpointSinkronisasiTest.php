<?php

namespace Tests\Feature\MasterData;

use App\Models\RiwayatSinkronisasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\TiruMasterData;
use Tests\TestCase;

class EndpointSinkronisasiTest extends TestCase
{
    use RefreshDatabase, TiruMasterData;

    public function test_admin_menjalankan_sinkronisasi_dan_melihat_riwayatnya(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Yayasan']);
        $this->tiruDaftarMaster(
            [$this->akunSiswaMaster(100), $this->akunPegawaiMaster(10)],
            [$this->bangunanMaster(7, 'GDG-ASR-PA')],
        );

        $this->masukSebagai($admin)->postJson('/api/v1/sinkronisasi')
            ->assertOk()
            ->assertJsonPath('message', 'Sinkronisasi selesai. Pengguna: 2 dibuat. Gedung: 1 dibuat.')
            ->assertJsonPath('data.status', 'sukses')
            ->assertJsonPath('data.pemicu', 'manual')
            ->assertJsonPath('data.dipicu_oleh.name', 'Admin Yayasan')
            ->assertJsonPath('data.ringkasan.pengguna.jumlah.dibuat', 2);

        $this->getJson('/api/v1/sinkronisasi')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'sukses')
            ->assertJsonPath('meta.server', 'mdm.test')
            ->assertJsonPath('meta.token_terpasang', true)
            ->assertJsonPath('meta.berjalan', false)
            ->assertJsonPath('meta.jumlah.pengguna_master', 2)
            ->assertJsonMissingPath('meta.token');
    }

    public function test_bagian_bisa_dipilih(): void
    {
        $this->tiruDaftarMaster([$this->akunSiswaMaster(100)], [$this->bangunanMaster(7, 'GDG-ASR-PA')]);

        $this->masukSebagai(User::factory()->admin()->create())
            ->postJson('/api/v1/sinkronisasi', ['bagian' => ['gedung']])
            ->assertOk()
            ->assertJsonPath('data.bagian', ['gedung']);

        $this->assertSame(1, User::query()->count(), 'Pengguna tidak ikut disinkronkan.');
        $this->postJson('/api/v1/sinkronisasi', ['bagian' => ['kamar']])->assertJsonValidationErrors('bagian.0');
    }

    public function test_master_data_gagal_mengembalikan_503_dan_tetap_tercatat(): void
    {
        Http::fake(['mdm.test/*' => Http::failedConnection()]);

        $this->masukSebagai(User::factory()->admin()->create())
            ->postJson('/api/v1/sinkronisasi')
            ->assertStatus(503)
            ->assertJsonPath('data.status', 'gagal');

        $this->assertSame(1, RiwayatSinkronisasi::query()->count());
    }

    public function test_sinkronisasi_ganda_ditolak(): void
    {
        $kunci = Cache::lock('sinkronisasi-master-data', 60);
        $kunci->get();

        $this->masukSebagai(User::factory()->admin()->create())
            ->postJson('/api/v1/sinkronisasi')
            ->assertConflict();

        $this->getJson('/api/v1/sinkronisasi')->assertJsonPath('meta.berjalan', true);

        $kunci->release();
    }

    public function test_hanya_admin_yang_boleh(): void
    {
        $this->masukSebagai(User::factory()->pengelola()->create())->postJson('/api/v1/sinkronisasi')->assertForbidden();
        $this->getJson('/api/v1/sinkronisasi')->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_perintah_artisan_sinkron(): void
    {
        $this->tiruDaftarMaster([$this->akunSiswaMaster(100)], []);

        $this->artisan('master:sinkron', ['--bagian' => ['pengguna']])
            ->expectsOutputToContain('1 dibuat')
            ->assertSuccessful();

        $this->assertSame('perintah', RiwayatSinkronisasi::query()->sole()->pemicu);
    }

    public function test_perintah_artisan_gagal_bila_master_data_error(): void
    {
        Http::fake(['mdm.test/*' => Http::response([], 500)]);

        $this->artisan('master:sinkron', ['--pemicu' => 'jadwal'])->assertFailed();

        $this->assertSame('jadwal', RiwayatSinkronisasi::query()->sole()->pemicu);
    }

    public function test_riwayat_yang_terhenti_ditandai_gagal_saat_sinkron_berikutnya(): void
    {
        $macet = RiwayatSinkronisasi::query()->create([
            'status' => 'berjalan', 'sumber' => 'http', 'pemicu' => 'jadwal', 'bagian' => ['pengguna'], 'mulai_at' => now()->subHour(),
        ]);
        $this->tiruDaftarMaster([$this->akunSiswaMaster(100)], []);

        $this->artisan('master:sinkron', ['--bagian' => ['pengguna']])->assertSuccessful();

        $this->assertSame('gagal', $macet->fresh()?->status->value);
    }
}
