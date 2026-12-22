<?php

namespace Database\Seeders\Concerns;

use App\Enums\Role;
use App\Models\Gedung;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use GdImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Bahan bersama seeder demo (AsramaDemoSeeder dan bagian-bagiannya).
 *
 * Data demo dibuat lewat Service yang sama dengan aplikasi, jadi selalu lolos aturan bisnis. Kejadian
 * lampau "diputar ulang" pada jamnya dengan pada(): created_at, diproses_at, keluar_at, dsb. ikut
 * jam kejadian, dan kejadian yang jamnya belum tiba tidak dijalankan.
 */
trait DataDemo
{
    /** users.id Master Data di fixture (database/fixtures/master-data/pengguna.json), unit BOARDING. */
    protected const MUSYRIF_PUTRA = 10;   // Ustadz Ahmad Fauzi, Lc. (guru + musyrif)

    protected const MUSYRIF_PUTRI = 11;   // Ustadzah Siti Aminah, S.Pd.I. (guru + musyrif)

    protected const PENGELOLA = 12;       // Ustadz Hasan Basri, M.Pd.I. (staf), dinaikkan jadi pengelola di SiBoard

    protected const ASRAMA_PUTRA = 'GDG-ASR-PA';

    protected const ASRAMA_PUTRI = 'GDG-ASR-PI';

    /** PNG 1×1 piksel, dipakai bila ekstensi GD tidak ada. */
    private const PNG_KOSONG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function pastikanBukanProduksi(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(class_basename(static::class).' berisi data demo dan tidak boleh dijalankan di produksi.');
        }
    }

    protected function admin(): User
    {
        return User::query()->whereNull('master_user_id')->where('role', Role::Admin)->aktif()->orderBy('id')->first()
            ?? throw new RuntimeException('Belum ada admin lokal. Jalankan AdminSeeder dulu.');
    }

    /** Akun cermin dari fixture Master Data, berdasarkan users.id di Master Data. */
    protected function akun(int $masterUserId): User
    {
        return User::query()->where('master_user_id', $masterUserId)->first()
            ?? throw new RuntimeException("Akun Master Data #{$masterUserId} tidak ada. Jalankan MasterDataDemoSeeder dulu, atau sesuaikan ID di DataDemo bila fixture diganti.");
    }

    protected function gedung(string $kode): Gedung
    {
        return Gedung::query()->where('kode', $kode)->first()
            ?? throw new RuntimeException("Gedung {$kode} tidak ada. Jalankan MasterDataDemoSeeder & GedungKamarDemoSeeder dulu.");
    }

    /**
     * Siswa aktif yang sedang menghuni gedung itu, urut ID Master Data (stabil antar-seed).
     *
     * @return Collection<int, User>
     */
    protected function penghuni(string $kodeGedung): Collection
    {
        return User::query()->siswa()->aktif()
            ->whereHas('penempatanAktif.kamar.gedung', fn (Builder $g) => $g->where('kode', $kodeGedung))
            ->orderBy('master_user_id')
            ->get();
    }

    /**
     * Jalankan $aksi seolah-olah jam menunjukkan $waktu, lalu kembalikan jam semula (termasuk jam
     * tiruan milik test).
     *
     * @template T
     *
     * @param  callable(): T  $aksi
     * @return T
     */
    protected function pada(CarbonInterface $waktu, callable $aksi): mixed
    {
        $semula = Carbon::getTestNow();
        Carbon::setTestNow($waktu);

        try {
            return $aksi();
        } finally {
            Carbon::setTestNow($semula);
        }
    }

    /**
     * Seperti pada(), tetapi hanya bila $waktu sudah lewat dari $sekarang. Dipakai untuk alur yang
     * keadaannya bergantung pada jam seed (mis. kunjungan sore ini: dijadwalkan → berlangsung → selesai).
     *
     * @param  callable(): mixed  $aksi
     */
    protected function bilaSudah(CarbonImmutable $sekarang, CarbonInterface $waktu, callable $aksi): bool
    {
        if ($waktu->greaterThan($sekarang)) {
            return false;
        }

        $this->pada($waktu, $aksi);

        return true;
    }

    /**
     * Foto bukti contoh (JPG bertuliskan judul & keterangan) sebagai unggahan sementara, supaya izin
     * demo punya bukti yang bisa dibuka seperti izin sungguhan.
     */
    protected function fotoBukti(string $judul, string ...$baris): UploadedFile
    {
        $nama = Str::slug($judul);
        $gambar = function_exists('imagecreatetruecolor') ? imagecreatetruecolor(600, 800) : false;

        if ($gambar === false) {
            return UploadedFile::fake()->createWithContent("{$nama}.png", base64_decode(self::PNG_KOSONG, true) ?: throw new RuntimeException('PNG cadangan rusak.'));
        }

        imagefilledrectangle($gambar, 0, 0, 599, 799, $this->warna($gambar, 250, 248, 240));
        imagefilledrectangle($gambar, 0, 0, 599, 72, $this->warna($gambar, 22, 101, 52));
        imagestring($gambar, 5, 24, 28, 'CONTOH BUKTI - DATA DEMO SIBOARD', $this->warna($gambar, 255, 255, 255));
        imagerectangle($gambar, 16, 96, 583, 783, $this->warna($gambar, 200, 196, 184));

        $tinta = $this->warna($gambar, 40, 40, 40);
        $y = 120;
        foreach ([Str::upper($judul), '', ...$baris] as $teks) {
            foreach (explode("\n", wordwrap(Str::ascii($teks), 64, "\n", true)) as $potongan) {
                imagestring($gambar, 4, 32, $y, $potongan, $tinta);
                $y += 24;
            }
        }

        ob_start();
        imagejpeg($gambar, null, 80);
        $isi = ob_get_clean();

        if ($isi === false || $isi === '') {
            throw new RuntimeException("Foto bukti contoh \"{$judul}\" gagal dibuat.");
        }

        return UploadedFile::fake()->createWithContent("{$nama}.jpg", $isi);
    }

    /**
     * @param  int<0, 255>  $r
     * @param  int<0, 255>  $g
     * @param  int<0, 255>  $b
     */
    private function warna(GdImage $gambar, int $r, int $g, int $b): int
    {
        // Gambar truecolor: warna = nilai RGB terkemas, jadi hitam bernilai 0 (sah); hanya false yang gagal.
        $warna = imagecolorallocate($gambar, $r, $g, $b);

        return $warna !== false ? $warna : throw new RuntimeException('Warna foto bukti contoh gagal dialokasikan.');
    }
}
