<?php

namespace App\Services\MasterData;

use App\Enums\StatusSinkronisasi;
use App\Models\RiwayatSinkronisasi;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Menarik seluruh pengguna dan/atau bangunan dari Master Data ke tabel cermin, lalu mencatat
 * hasilnya di `sinkronisasi_master`.
 *
 * Data ditarik lengkap dulu sebelum ada yang ditulis, jadi bila Master Data gagal di tengah jalan
 * tidak ada perubahan setengah jadi pada bagian tersebut. Hanya satu sinkronisasi berjalan dalam
 * satu waktu (cache lock).
 */
final class Sinkronisasi
{
    public const BAGIAN = ['pengguna', 'gedung'];

    private const KUNCI = 'sinkronisasi-master-data';

    public function __construct(
        private readonly MasterDataClient $client,
        private readonly CerminPengguna $cerminPengguna,
        private readonly CerminGedung $cerminGedung,
    ) {}

    /**
     * @param  list<string>  $bagian
     *
     * @throws SinkronisasiSedangBerjalan
     */
    public function jalankan(array $bagian = self::BAGIAN, string $pemicu = 'manual', ?User $oleh = null): RiwayatSinkronisasi
    {
        $bagian = array_values(array_intersect(self::BAGIAN, $bagian));
        $bagian = $bagian === [] ? self::BAGIAN : $bagian;

        $kunci = Cache::lock(self::KUNCI, 30 * 60);

        if (! $kunci->get()) {
            throw new SinkronisasiSedangBerjalan;
        }

        try {
            $this->tutupYangTerhenti();

            $riwayat = RiwayatSinkronisasi::query()->create([
                'status' => StatusSinkronisasi::Berjalan,
                'sumber' => $this->client->sumber(),
                'pemicu' => $pemicu,
                'dipicu_oleh' => $oleh?->id,
                'bagian' => $bagian,
                'mulai_at' => now(),
            ]);

            $ringkasan = [];

            try {
                foreach ($bagian as $b) {
                    $ringkasan[$b] = ($b === 'pengguna' ? $this->pengguna() : $this->gedung())->toArray();
                }

                $riwayat->update([
                    'status' => StatusSinkronisasi::Sukses,
                    'ringkasan' => $ringkasan,
                    'pesan' => self::pesanSukses($ringkasan),
                    'selesai_at' => now(),
                ]);
            } catch (MasterDataTidakTersedia $e) {
                $riwayat->update([
                    'status' => StatusSinkronisasi::Gagal,
                    'ringkasan' => $ringkasan === [] ? null : $ringkasan,
                    'pesan' => $e->getMessage(),
                    'selesai_at' => now(),
                ]);
            } catch (Throwable $e) {
                $riwayat->update([
                    'status' => StatusSinkronisasi::Gagal,
                    'ringkasan' => $ringkasan === [] ? null : $ringkasan,
                    'pesan' => 'Kesalahan tak terduga ('.class_basename($e).'). Detail ada di log aplikasi.',
                    'selesai_at' => now(),
                ]);

                throw $e;
            }

            return $riwayat;
        } finally {
            $kunci->release();
        }
    }

    public function sedangBerjalan(): bool
    {
        $kunci = Cache::lock(self::KUNCI, 1);

        if ($kunci->get()) {
            $kunci->release();

            return false;
        }

        return true;
    }

    private function pengguna(): RingkasanSinkron
    {
        $daftar = $this->client->pengguna();
        $catat = new RingkasanSinkron;
        $catat->tambah('diterima', count($daftar));

        // Respons kosong (token salah unit, database master kosong) tidak boleh menonaktifkan semua akun.
        if ($daftar === [] && User::query()->whereNotNull('master_user_id')->exists()) {
            throw new MasterDataTidakTersedia(
                'Master Data mengembalikan 0 pengguna. Sinkronisasi dibatalkan agar akun yang ada tidak ikut dinonaktifkan.',
            );
        }

        $id = [];
        foreach ($daftar as $p) {
            $id[] = $p->id;
            $this->cerminPengguna->simpan($p, $catat);
        }

        $this->cerminPengguna->tandaiYangHilang($id, $catat);

        return $catat;
    }

    private function gedung(): RingkasanSinkron
    {
        $daftar = $this->client->bangunan();
        $catat = new RingkasanSinkron;
        $catat->tambah('diterima', count($daftar));

        $id = [];
        foreach ($daftar as $b) {
            $id[] = $b->id;
            $this->cerminGedung->simpan($b, $catat);
        }

        // Daftar kosong tidak dianggap "semua bangunan dihapus".
        if ($daftar !== []) {
            $this->cerminGedung->tandaiYangHilang($id, $catat);
        }

        return $catat;
    }

    /** Proses yang mati di tengah jalan meninggalkan status "berjalan"; tandai gagal. */
    private function tutupYangTerhenti(): void
    {
        RiwayatSinkronisasi::query()
            ->where('status', StatusSinkronisasi::Berjalan)
            ->update([
                'status' => StatusSinkronisasi::Gagal,
                'pesan' => 'Terhenti sebelum selesai (proses dihentikan atau waktu habis).',
                'selesai_at' => now(),
            ]);
    }

    /**
     * Contoh: "Pengguna: 3 dibuat, 25 diperbarui, 1 dinonaktifkan. Gedung: tidak ada perubahan."
     *
     * @param  array<string, array{jumlah: array<string, int>, konflik: list<string>}>  $ringkasan
     */
    public static function pesanSukses(array $ringkasan): string
    {
        $label = [
            'dibuat' => 'dibuat',
            'ditautkan' => 'ditautkan',
            'diperbarui' => 'diperbarui',
            'area_diperbarui' => 'area diperbarui dari Master Data',
            'dinonaktifkan' => 'dinonaktifkan',
            'diaktifkan_kembali' => 'diaktifkan kembali',
            'penempatan_ditutup' => 'keluar kamar',
            'konflik' => 'konflik',
        ];

        $kalimat = [];
        foreach ($ringkasan as $bagian => $isi) {
            $rincian = [];
            foreach ($label as $kunci => $teks) {
                $n = $isi['jumlah'][$kunci] ?? 0;
                if ($n > 0) {
                    $rincian[] = "{$n} {$teks}";
                }
            }

            $kalimat[] = ucfirst($bagian).': '.($rincian === [] ? 'tidak ada perubahan' : implode(', ', $rincian));
        }

        return implode('. ', $kalimat).'.';
    }
}
