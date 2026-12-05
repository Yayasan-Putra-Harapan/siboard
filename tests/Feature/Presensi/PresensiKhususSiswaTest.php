<?php

namespace Tests\Feature\Presensi;

use App\Enums\JenisGedung;
use App\Enums\KategoriPresensi;
use App\Models\Gedung;
use App\Models\User;
use App\Services\MasterData\Sinkronisasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\TiruMasterData;
use Tests\TestCase;

/**
 * Presensi guru & karyawan pindah ke aplikasi Presensi Pegawai; SiBoard hanya presensi siswa asrama.
 */
class PresensiKhususSiswaTest extends TestCase
{
    use RefreshDatabase, TiruMasterData;

    public function test_sesi_dan_hari_libur_tanpa_kategori_otomatis_untuk_siswa(): void
    {
        $masjid = Gedung::factory()->jenis(JenisGedung::Masjid)->denganArea(-7.42, 109.24)->create();
        $this->masukSebagai(User::factory()->admin()->create());

        $this->postJson('/api/v1/presensi/sesi', [
            'nama' => 'Subuh', 'hari' => [1, 2, 3, 4, 5, 6, 7], 'jam_mulai' => '04:15', 'jam_selesai' => '05:00',
            'gedung_ids' => [$masjid->id], 'is_active' => true,
        ])->assertCreated()->assertJsonPath('data.kategori', ['siswa']);

        $this->postJson('/api/v1/presensi/hari-libur', ['mulai' => '2026-12-25', 'selesai' => '2026-12-25', 'keterangan' => 'Libur Natal'])
            ->assertCreated()
            ->assertJsonPath('data.kategori', ['siswa']);

        $this->postJson('/api/v1/presensi/hari-libur', ['mulai' => '2026-12-26', 'selesai' => '2026-12-26', 'keterangan' => 'Cuti pegawai', 'kategori' => ['guru']])
            ->assertJsonValidationErrors('kategori.0');
    }

    public function test_sinkronisasi_hanya_mengambil_pegawai_unit_boarding(): void
    {
        config(['master_data.cakupan.unit_karyawan' => ['BOARDING']]);
        $this->tiruDaftarMaster([
            $this->akunPegawaiMaster(10, ['role' => 'staf'], unit: 'BOARDING'),
            $this->akunPegawaiMaster(11, ['role' => 'guru'], unit: 'SMA'),
            $this->akunSiswaMaster(100),
        ]);

        app(Sinkronisasi::class)->jalankan(['pengguna'], 'perintah');

        $this->assertEqualsCanonicalizing([10, 100], User::query()->pluck('master_user_id')->all());
        $this->assertNull(User::query()->where('master_user_id', 10)->value('kategori'));
        $this->assertSame(KategoriPresensi::Siswa, User::query()->where('master_user_id', 100)->value('kategori'));
    }

    public function test_migrasi_membersihkan_data_presensi_pegawai_lama(): void
    {
        $guru = User::factory()->guru()->create();
        $siswa = User::factory()->siswa('L')->create();
        DB::table('users')->where('id', $guru->id)->update(['kategori' => 'guru']);

        $sesi = fn (string $nama, array $kategori) => DB::table('sesi_presensi')->insertGetId([
            'nama' => $nama, 'kategori' => json_encode($kategori), 'hari' => json_encode([1]),
            'jam_mulai' => '06:00', 'jam_selesai' => '07:00', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $campuran = $sesi('Upacara', ['guru', 'siswa']);
        $pegawai = $sesi('Masuk Kerja', ['guru', 'karyawan']);

        $libur = fn (string $ket, array $kategori) => DB::table('hari_libur')->insertGetId([
            'mulai' => '2026-12-01', 'selesai' => '2026-12-01', 'keterangan' => $ket, 'kategori' => json_encode($kategori),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $liburBersama = $libur('Libur bersama', ['guru', 'karyawan', 'siswa']);
        $liburPegawai = $libur('Rapat guru', ['guru']);

        (require database_path('migrations/2026_12_05_000001_presensi_khusus_siswa.php'))->up();

        $this->assertNull(DB::table('users')->where('id', $guru->id)->value('kategori'));
        $this->assertSame('siswa', DB::table('users')->where('id', $siswa->id)->value('kategori'));

        $this->assertSame(['siswa'], json_decode((string) DB::table('sesi_presensi')->where('id', $campuran)->value('kategori'), true));
        $this->assertTrue((bool) DB::table('sesi_presensi')->where('id', $campuran)->value('is_active'));

        $sesiPegawai = DB::table('sesi_presensi')->where('id', $pegawai)->first();
        $this->assertFalse((bool) $sesiPegawai?->is_active, 'Sesi khusus pegawai dinonaktifkan, riwayatnya tetap ada.');
        $this->assertStringContainsString('Presensi Pegawai', (string) $sesiPegawai?->keterangan);

        $this->assertSame(['siswa'], json_decode((string) DB::table('hari_libur')->where('id', $liburBersama)->value('kategori'), true));
        $this->assertFalse(DB::table('hari_libur')->where('id', $liburPegawai)->exists());
    }
}
