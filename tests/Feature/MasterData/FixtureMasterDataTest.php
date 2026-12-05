<?php

namespace Tests\Feature\MasterData;

use App\Enums\Role;
use App\Models\Gedung;
use App\Models\PenghuniKamar;
use App\Models\RiwayatSinkronisasi;
use App\Models\User;
use App\Services\MasterData\FakeMasterDataClient;
use App\Services\MasterData\MasterDataClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/**
 * Fixture JSON (database/fixtures/master-data) dipakai seeder demo dan MDM_DRIVER=fake.
 */
class FixtureMasterDataTest extends TestCase
{
    use RefreshDatabase;

    private function pakaiFixture(): void
    {
        config(['master_data.driver' => 'fake']);
        $this->app->forgetInstance(MasterDataClient::class);
    }

    public function test_seeder_demo_mengisi_data_lewat_sinkronisasi_fixture(): void
    {
        $this->seed();

        $riwayat = RiwayatSinkronisasi::query()->sole();
        $this->assertSame('seeder', $riwayat->pemicu);
        $this->assertSame('fake', $riwayat->sumber);

        // 30 siswa Boarding aktif + 6 pegawai aktif dari fixture, + 1 admin lokal.
        $this->assertSame(30, User::query()->where('role', Role::Siswa)->count());
        $this->assertSame(36, User::query()->whereNotNull('master_user_id')->count());
        $this->assertSame(['admin@siboard.test'], User::query()->whereNull('master_user_id')->pluck('email')->all());

        $musyrif = User::query()->where('role', Role::Musyrif)->orderBy('master_user_id')->pluck('master_user_id')->all();
        $this->assertSame([10, 11], $musyrif); // Ahmad Fauzi, Siti Aminah

        $this->assertSame(8, Gedung::query()->whereNotNull('master_bangunan_id')->count());
        $this->assertSame(['KTR', 'MSJ'], Gedung::query()->whereNull('master_bangunan_id')->orderBy('kode')->pluck('kode')->all());
        $this->assertSame('L', Gedung::query()->where('kode', 'GDG-ASR-PA')->value('peruntukan'));

        // 2 siswa per jenis kelamin sengaja belum ditempatkan.
        $this->assertSame(26, PenghuniKamar::query()->whereNull('tanggal_keluar')->count());

        Http::assertNothingSent();
    }

    public function test_driver_fake_bisa_login_dengan_nisn_dan_email(): void
    {
        $this->pakaiFixture();

        $this->postJson('/api/v1/auth/login', ['login' => '0091234501', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.name', 'Muhammad Rizki')
            ->assertJsonPath('user.role', 'siswa');

        $this->postJson('/api/v1/auth/login', ['login' => 'budi.santoso@putraharapan.sch.id', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.role', 'guru')
            ->assertJsonPath('user.email', null);

        // Siswa lulus di fixture ditolak oleh "Master Data".
        $this->postJson('/api/v1/auth/login', ['login' => '0091234516', 'password' => 'password'])
            ->assertJsonValidationErrors('login');

        Http::assertNothingSent();
    }

    public function test_driver_fake_ditolak_di_produksi(): void
    {
        $this->pakaiFixture();
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('MDM_DRIVER=fake');

        $this->app->make(MasterDataClient::class);
    }

    public function test_fixture_memuat_kasus_yang_didokumentasikan(): void
    {
        $fixture = new FakeMasterDataClient((string) config('master_data.fixtures'), 'password');

        $pengguna = collect($fixture->pengguna())->keyBy('id');
        $this->assertCount(45, $pengguna);
        $this->assertSame('lulus', $pengguna[115]->siswa?->status);
        $this->assertSame('mutasi', $pengguna[131]->siswa?->status);
        $this->assertNull($pengguna[140]->siswa, 'Siswa terhapus: relasi siswa null.');
        $this->assertSame('SMA', $pengguna[150]->unitKode);
        $this->assertSame('orang_tua', $pengguna[160]->role);

        $this->assertSame(
            ['GDG-PG', 'GDG-TK', 'GDG-SD-A', 'GDG-SD-B', 'GDG-SMP', 'GDG-SMA', 'GDG-ASR-PA', 'GDG-ASR-PI'],
            array_map(fn ($b) => $b->kode, $fixture->bangunan()),
        );
    }
}
