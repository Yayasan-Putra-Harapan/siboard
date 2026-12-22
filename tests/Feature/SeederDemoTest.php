<?php

namespace Tests\Feature;

use App\Enums\JenisIzin;
use App\Enums\Role;
use App\Enums\StatusIzin;
use App\Models\Gedung;
use App\Models\HariLibur;
use App\Models\Izin;
use App\Models\KoreksiKehadiran;
use App\Models\Kunjungan;
use App\Models\Pelanggaran;
use App\Models\Pengumuman;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Services\Presensi\Geo;
use Carbon\CarbonImmutable;
use Database\Seeders\AdminSeeder;
use Database\Seeders\AsramaDemoSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PresensiDemoSeeder;
use Database\Seeders\SesiPresensiDemoSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Data demo dibuat lewat Service aplikasi; test ini menjaga agar isinya tetap lengkap dan sah setelah
 * aturan bisnis berubah. Jam seed dibekukan (lihat SAAT_SEED) supaya hasilnya tetap.
 */
class SeederDemoTest extends TestCase
{
    use RefreshDatabase;

    /** Isya (19.10–19.45, batas 19.20) baru dibuka 5 menit: sebagian siswa sudah presensi, sisanya belum. */
    private const SAAT_SEED = '2026-12-09 19:15:00';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['master_data.cakupan.unit_karyawan' => ['BOARDING']]);
        $this->travelTo(CarbonImmutable::parse(self::SAAT_SEED));
    }

    public function test_izin_demo_mencakup_semua_status_dan_jenis_dengan_bukti(): void
    {
        $this->seed();

        // Jam tiruan test kembali seperti semula setelah seeder "memutar ulang" kejadian lampau.
        $this->assertSame(self::SAAT_SEED, now()->format('Y-m-d H:i:s'));

        $this->assertEqualsCanonicalizing(StatusIzin::values(), DB::table('izin')->distinct()->pluck('status')->all());
        $this->assertEqualsCanonicalizing(JenisIzin::values(), DB::table('izin')->distinct()->pluck('jenis')->all());

        // Bukti wajib, kecuali izin sakit yang diberikan dari catatan kesehatan.
        $this->assertSame(0, Izin::query()->whereNull('bukti_path')->whereNull('catatan_kesehatan_id')->count());
        foreach (Izin::query()->whereNotNull('bukti_path')->pluck('bukti_path') as $path) {
            Storage::disk('local')->assertExists($path);
        }

        // Aturan aplikasi: paling banyak satu izin belum selesai per siswa.
        $ganda = DB::table('izin')
            ->select('siswa_id')
            ->whereIn('status', [StatusIzin::Diajukan->value, ...StatusIzin::nilaiAktif()])
            ->groupBy('siswa_id')->havingRaw('COUNT(*) > 1')->count();
        $this->assertSame(0, $ganda);

        // Izin keluar yang lewat rencana kembali (tab "terlambat").
        $this->assertSame(1, Izin::query()->where('status', StatusIzin::Keluar)->where('rencana_kembali', '<', now())->count());

        // Dispensasi: MTQ (selesai) dan study tour (mendatang, satu dibatalkan), masing-masing satu kelompok.
        $dispensasi = Izin::query()->where('jenis', JenisIzin::Dispensasi)->get()->groupBy('kelompok');
        $this->assertCount(2, $dispensasi);
        $status = $dispensasi->map(fn ($izin) => $izin->countBy(fn (Izin $i) => $i->status->value)->sortKeys()->all())->values()->all();
        $this->assertEqualsCanonicalizing([['kembali' => 3], ['dibatalkan' => 1, 'disetujui' => 3]], $status);

        // Izin sakit dari kesehatan: satu masih berjalan, satu selesai saat catatannya diubah ke sembuh.
        $sakit = Izin::query()->whereNotNull('catatan_kesehatan_id')->pluck('status')->map(fn (StatusIzin $s) => $s->value)->sort()->values()->all();
        $this->assertSame(['disetujui', 'kembali'], $sakit);

        // Kejadian disimpan pada jamnya: izin pulang yang ditolak diajukan 6 hari lalu pukul 19.00.
        $ditolak = Izin::query()->where('status', StatusIzin::Ditolak)->sole();
        $this->assertSame('2026-12-03 19:00', $ditolak->created_at?->format('Y-m-d H:i'));
        $this->assertSame('2026-12-03 20:15', $ditolak->diproses_at?->format('Y-m-d H:i'));
    }

    public function test_aktivitas_lain_dan_peran_petugas_demo(): void
    {
        $this->seed();

        $pembinaan = Pelanggaran::query()->pluck('status_pembinaan')->map->value->unique()->sort()->values()->all();
        $this->assertSame(['belum', 'proses', 'selesai'], $pembinaan);
        $this->assertSame(2, Pelanggaran::query()->whereHas('kategori', fn ($k) => $k->where('nama', 'Berkelahi'))->sole()->pembinaan()->count());

        // Pukul 19.15 kunjungan sore ini (15.30) sudah check-out.
        $this->assertEqualsCanonicalizing(['batal', 'dijadwalkan', 'selesai'], Kunjungan::query()->distinct()->pluck('status')->map->value->all());
        $this->assertSame(2, Kunjungan::query()->where('status', 'selesai')->count());

        $this->assertSame(5, Pengumuman::query()->count());
        $this->assertSame(1, Pengumuman::query()->whereNull('terbit_at')->count());

        // Musyrif binaan dari Master Data; asrama putra dibina Ahmad Fauzi.
        $putra = Gedung::query()->where('kode', 'GDG-ASR-PA')->sole();
        $this->assertSame([10], $putra->musyrif()->pluck('master_user_id')->all());
        $this->assertSame(13, User::query()->where('master_user_id', 10)->sole()->siswaTerlihat()->count());

        // Satu siswa pernah pindah kamar.
        $this->assertSame(1, DB::table('penghuni_kamar')->whereNotNull('tanggal_keluar')->count());
    }

    public function test_jadwal_dan_riwayat_presensi_demo_konsisten(): void
    {
        $this->seed();
        $sekarang = now();

        $sesi = SesiPresensi::query()->with('gedung')->get();
        $this->assertCount(6, $sesi);
        foreach ($sesi as $s) {
            $this->assertSame(['siswa'], $s->kategori);
            $this->assertTrue($s->gedung->contains(fn (Gedung $g) => $g->punyaArea()), "{$s->nama} tidak punya lokasi ber-area.");
        }

        $libur = HariLibur::query()->orderBy('mulai')->get()->map(fn (HariLibur $h) => [$h->keterangan, $h->mulai->format('Y-m-d'), $h->selesai->format('Y-m-d')]);
        $this->assertSame([
            ['Pulang bulanan', '2026-11-14', '2026-11-15'],
            ['Libur akhir semester', '2026-12-21', '2027-01-03'],
        ], $libur->all());
        $this->assertSame(0, Presensi::query()->whereBetween('tanggal', ['2026-11-14', '2026-11-15'])->count());

        $presensi = Presensi::query()->with(['sesi', 'gedung'])->get();
        $this->assertGreaterThan(1000, $presensi->count());
        foreach ($presensi as $p) {
            [$buka, $tutup] = $p->sesi->jendela($p->tanggal);
            $this->assertTrue($p->waktu->betweenIncluded($buka, $tutup->subSecond()) && $p->waktu->lessThanOrEqualTo($sekarang), "Presensi #{$p->id} di luar jendela.");
            $this->assertSame($p->sesi->batas_tepat_waktu === null ? 'hadir' : ($p->sesi->tepatWaktu($p->waktu) ? 'tepat_waktu' : 'terlambat'), $p->status->value);
            $this->assertTrue(Geo::titikDalamPoligon($p->latitude, $p->longitude, $p->gedung->poligon ?? []), "Presensi #{$p->id} di luar area.");
        }

        // Siswa yang sedang izin keluar tidak presensi sejak ia keluar.
        $keluar = Izin::query()->where('status', StatusIzin::Keluar)->sole();
        $this->assertSame(0, Presensi::query()->where('user_id', $keluar->siswa_id)->where('waktu', '>=', $keluar->keluar_at)->count());

        // Isya sedang dibuka: sebagian sudah presensi, sisanya masih "belum".
        $isya = $sesi->firstWhere('nama', 'Isya Berjamaah');
        $hadirIsya = Presensi::query()->whereBelongsTo($isya, 'sesi')->whereDate('tanggal', $sekarang)->count();
        $this->assertGreaterThan(0, $hadirIsya);
        $this->assertLessThan(24, $hadirIsya); // 26 penghuni − 2 berhalangan (izin keluar, sakit)

        // Koreksi oleh dua musyrif (H+2) dan pengelola, hanya untuk sesi yang memang tanpa presensi.
        $koreksi = KoreksiKehadiran::query()->with('pencatat')->get();
        $this->assertEqualsCanonicalizing([10, 11, 12], $koreksi->map(fn (KoreksiKehadiran $k) => $k->pencatat->master_user_id)->all());
        foreach ($koreksi as $k) {
            $this->assertFalse(Presensi::query()->where([
                'user_id' => $k->user_id, 'sesi_presensi_id' => $k->sesi_presensi_id, 'tanggal' => $k->tanggal->format('Y-m-d'),
            ])->exists());
        }
    }

    public function test_seeder_jadwal_dan_presensi_aman_diulang(): void
    {
        $this->seed();
        $jumlah = fn () => [SesiPresensi::query()->count(), HariLibur::query()->count(), Presensi::query()->count(), KoreksiKehadiran::query()->count()];
        $sebelum = $jumlah();

        $this->seed(SesiPresensiDemoSeeder::class);
        $this->seed(PresensiDemoSeeder::class);

        $this->assertSame($sebelum, $jumlah());
    }

    public function test_produksi_hanya_membuat_admin_awal_dari_env(): void
    {
        $this->app['env'] = 'production';
        $jalankan = fn (string $kelas) => $this->siapkanSeeder($kelas)->__invoke();

        try {
            $jalankan(DatabaseSeeder::class);
            $this->fail('Tanpa ADMIN_AWAL_* seharusnya ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ADMIN_AWAL_EMAIL', $e->getMessage());
        }

        config(['asrama.admin_awal' => ['nama' => 'Admin TI', 'email' => 'IT@putraharapan.sch.id', 'password' => 'pendek']]);
        try {
            $jalankan(AdminSeeder::class);
            $this->fail('Kata sandi pendek seharusnya ditolak di produksi.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Admin awal ditolak', $e->getMessage());
        }

        // Aturan kata sandi produksi ikut memeriksa kebocoran ke Have I Been Pwned: dijawab "tidak bocor".
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
        config(['asrama.admin_awal.password' => 'Kata-Sandi-Panjang-2026']);
        $jalankan(DatabaseSeeder::class);
        $jalankan(AdminSeeder::class); // diulang: tidak menggandakan

        $admin = User::query()->sole();
        $this->assertSame(['Admin TI', 'it@putraharapan.sch.id', Role::Admin], [$admin->name, $admin->email, $admin->role]);
        $this->assertNull($admin->master_user_id);
        $this->assertTrue(Hash::check('Kata-Sandi-Panjang-2026', (string) $admin->password));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('tidak boleh dijalankan di produksi');
        $jalankan(AsramaDemoSeeder::class);
    }

    /** Seeder dijalankan langsung: db:seed di produksi meminta konfirmasi interaktif. */
    private function siapkanSeeder(string $kelas): Seeder
    {
        $seeder = $this->app->make($kelas);
        $this->assertInstanceOf(Seeder::class, $seeder);

        return $seeder->setContainer($this->app);
    }
}
