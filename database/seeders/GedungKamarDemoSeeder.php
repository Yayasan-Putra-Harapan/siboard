<?php

namespace Database\Seeders;

use App\Enums\JenisGedung;
use App\Models\Gedung;
use App\Models\Kamar;
use App\Models\PenghuniKamar;
use App\Models\User;
use App\Services\Asrama\LayananKamar;
use App\Services\Master\LayananGedung;
use Database\Seeders\Concerns\DataDemo;
use Illuminate\Database\Seeder;

/**
 * Bagian gedung yang dikelola SiBoard, di atas gedung hasil sinkronisasi Master Data:
 *
 *  - asrama putra/putri (dari Master Data, area-nya masih kosong di sana): peruntukan, area yang
 *    digambar di SiBoard, dan musyrif binaan;
 *  - gedung lokal yang tidak tercatat di Master Data: Masjid Yayasan (punya area, lokasi sholat
 *    berjamaah) dan Kantor Yayasan (sengaja tanpa area, contoh peringatan "area belum diatur");
 *  - GDG-SMA tidak disentuh: area-nya dikirim Master Data (bentuk L), baca-saja di SiBoard;
 *  - 4 kamar per asrama, penghuni diisi sampai kapasitas − 1, 2 siswa per jenis kelamin sengaja
 *    belum ditempatkan (contoh fitur penempatan), dan 1 siswa pernah pindah kamar (contoh riwayat).
 *
 * Poligon adalah CONTOH di sekitar config('asrama.peta'), bukan lahan Yayasan Putra Harapan.
 */
class GedungKamarDemoSeeder extends Seeder
{
    use DataDemo;

    /** nama => [lantai, kapasitas] */
    private const KAMAR = ['101' => [1, 4], '102' => [1, 4], '201' => [2, 4], '202' => [2, 6]];

    private const BELUM_DITEMPATKAN = 2;

    public function run(LayananGedung $layananGedung, LayananKamar $layananKamar): void
    {
        $this->pastikanBukanProduksi();

        $lat = (float) config('asrama.peta.lat');
        $lng = (float) config('asrama.peta.lng');
        // Persegi panjang: sudut kiri atas (dLat, dLng) dari titik tengah, lalu tinggi & lebar (derajat).
        $kotak = fn (float $dLat, float $dLng, float $tinggi, float $lebar): array => [
            [$lat + $dLat, $lng + $dLng],
            [$lat + $dLat, $lng + $dLng + $lebar],
            [$lat + $dLat - $tinggi, $lng + $dLng + $lebar],
            [$lat + $dLat - $tinggi, $lng + $dLng],
        ];

        // Gedung lokal.
        $masjid = $layananGedung->simpan([
            'kode' => 'MSJ', 'nama' => 'Masjid Yayasan', 'jenis' => JenisGedung::Masjid->value,
            'keterangan' => 'Gedung lokal SiBoard (tidak tercatat sebagai bangunan di Master Data).', 'is_active' => true,
        ])->data;
        $layananGedung->simpanArea($masjid, $kotak(0.0003, -0.0002, 0.0003, 0.0004));

        $layananGedung->simpan([
            'kode' => 'KTR', 'nama' => 'Kantor Yayasan', 'jenis' => JenisGedung::Kantor->value,
            'keterangan' => 'Area belum diatur (contoh gedung tanpa poligon).', 'is_active' => true,
        ]);

        // Asrama dari Master Data: SiBoard melengkapi peruntukan, musyrif binaan, dan area.
        $asrama = [
            self::ASRAMA_PUTRA => ['L', self::MUSYRIF_PUTRA, 'A', $kotak(0.0009, -0.0010, 0.0004, 0.0006)],
            self::ASRAMA_PUTRI => ['P', self::MUSYRIF_PUTRI, 'B', $kotak(0.0009, 0.0004, 0.0004, 0.0006)],
        ];
        $masuk = now()->subMonths(4)->startOfMonth();

        foreach ($asrama as $kode => [$peruntukan, $musyrif, $awalan, $area]) {
            $gedung = $this->gedung($kode);
            $layananGedung->perbarui($gedung, [
                'jenis' => JenisGedung::Asrama->value,
                'peruntukan' => $peruntukan,
                'is_active' => true,
                'musyrif_ids' => [$this->akun($musyrif)->id],
            ]);
            $layananGedung->simpanArea($gedung, $area);

            $kamar = [];
            foreach (self::KAMAR as $nomor => [$lantai, $kapasitas]) {
                $kamar[] = $layananKamar->simpan([
                    'gedung_id' => $gedung->id, 'nama' => "{$awalan}-{$nomor}", 'lantai' => $lantai,
                    'kapasitas' => $kapasitas, 'is_active' => true,
                ])->data;
            }

            $this->pada($masuk->setTime(8, 0), fn () => $this->tempatkan($layananKamar, $kamar, $peruntukan, $masuk->format('Y-m-d')));
        }

        $this->pindahkanSatuSiswa($layananKamar);
    }

    /**
     * Isi kamar sampai kapasitas − 1 (sisakan satu tempat), urut ID Master Data.
     *
     * @param  list<Kamar>  $kamar
     */
    private function tempatkan(LayananKamar $layanan, array $kamar, string $jenisKelamin, string $tanggal): void
    {
        $calon = User::query()->siswa()->aktif()->where('jenis_kelamin', $jenisKelamin)->orderBy('master_user_id');
        $antrian = $calon->clone()->limit(max(0, $calon->count() - self::BELUM_DITEMPATKAN))->get();

        foreach ($kamar as $k) {
            for ($kasur = 1; $kasur < $k->kapasitas && $antrian->isNotEmpty(); $kasur++) {
                /** @var User $siswa */
                $siswa = $antrian->shift();
                $layanan->tempatkan($k, ['user_id' => $siswa->id, 'no_kasur' => (string) $kasur, 'tanggal_masuk' => $tanggal]);
            }
        }
    }

    /** Penghuni pertama A-101 pindah ke A-202 sebulan lalu (riwayat kamar & presensi tetap benar). */
    private function pindahkanSatuSiswa(LayananKamar $layanan): void
    {
        $putra = $this->gedung(self::ASRAMA_PUTRA);
        $asal = Kamar::query()->whereBelongsTo($putra)->where('nama', 'A-101')->firstOrFail();
        $tujuan = Kamar::query()->whereBelongsTo($putra)->where('nama', 'A-202')->firstOrFail();
        $penghuni = PenghuniKamar::query()->whereBelongsTo($asal)->whereNull('tanggal_keluar')->orderBy('id')->firstOrFail();
        $tanggal = now()->subMonthNoOverflow()->startOfWeek();
        $kasur = PenghuniKamar::query()->whereBelongsTo($tujuan)->whereNull('tanggal_keluar')->count() + 1;

        $this->pada($tanggal->setTime(16, 0), fn () => $layanan->pindah($penghuni, [
            'kamar_tujuan_id' => $tujuan->id,
            'tanggal' => $tanggal->format('Y-m-d'),
            'no_kasur' => (string) $kasur,
        ]));
    }
}
