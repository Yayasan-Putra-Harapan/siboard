<?php

namespace Database\Seeders;

use App\Models\Gedung;
use App\Models\HariLibur;
use App\Models\SesiPresensi;
use App\Services\Presensi\LayananHariLibur;
use App\Services\Presensi\LayananSesiPresensi;
use Database\Seeders\Concerns\DataDemo;
use Illuminate\Database\Seeder;

/**
 * Jadwal presensi siswa asrama contoh: sesi kegiatan dan hari libur. Jam & lokasi riil perlu
 * dikonfirmasi ke pengelola asrama. Dipanggil AsramaDemoSeeder, dan boleh dijalankan sendiri di
 * database yang sudah berisi gedung:
 *
 *   php artisan db:seed --class=SesiPresensiDemoSeeder
 *
 * Disimpan lewat LayananSesiPresensi (cek bentrok jam ikut berjalan) dan LayananHariLibur.
 * Aman diulang: sesi/hari libur yang namanya sudah ada dilewati; sesi yang gedungnya tidak ada juga.
 */
class SesiPresensiDemoSeeder extends Seeder
{
    use DataDemo;

    private const SETIAP_HARI = [1, 2, 3, 4, 5, 6, 7];

    /** nama, peruntukan, hari, buka, tutup, batas tepat waktu, kode gedung, keterangan */
    private const SESI = [
        ['Subuh Berjamaah', null, self::SETIAP_HARI, '04:15', '05:00', '04:30', ['MSJ'], 'Sholat subuh berjamaah di masjid.'],
        ['Kajian Ahad Pagi', null, [7], '06:00', '07:00', null, ['MSJ'], 'Kajian pekanan. Tanpa batas tepat waktu: yang datang tercatat "hadir".'],
        ['Maghrib Berjamaah', null, self::SETIAP_HARI, '17:50', '18:30', '18:05', ['MSJ'], null],
        ['Isya Berjamaah', null, self::SETIAP_HARI, '19:10', '19:45', '19:20', ['MSJ'], null],
        ['Apel Malam Putra', 'L', self::SETIAP_HARI, '21:00', '21:30', '21:10', [self::ASRAMA_PUTRA], 'Apel dan hitung penghuni di asrama putra.'],
        ['Apel Malam Putri', 'P', self::SETIAP_HARI, '21:00', '21:30', '21:10', [self::ASRAMA_PUTRI], 'Apel dan hitung penghuni di asrama putri.'],
    ];

    public function run(LayananSesiPresensi $layananSesi, LayananHariLibur $layananLibur): void
    {
        $this->pastikanBukanProduksi();

        foreach (self::SESI as [$nama, $peruntukan, $hari, $mulai, $selesai, $batas, $kodeGedung, $keterangan]) {
            if (SesiPresensi::query()->where('nama', $nama)->exists()) {
                $this->command?->line("  Lewati sesi {$nama}: sudah ada.");

                continue;
            }

            $gedung = Gedung::query()->whereIn('kode', $kodeGedung)->pluck('id')->all();
            if ($gedung === []) {
                $this->command?->warn("  Lewati sesi {$nama}: gedung ".implode(', ', $kodeGedung).' tidak ditemukan.');

                continue;
            }

            $layananSesi->simpan([
                'nama' => $nama,
                'peruntukan' => $peruntukan,
                'hari' => $hari,
                'jam_mulai' => $mulai,
                'jam_selesai' => $selesai,
                'batas_tepat_waktu' => $batas,
                'gedung_ids' => $gedung,
                'keterangan' => $keterangan,
                'is_active' => true,
            ]);
        }

        foreach ($this->hariLibur() as [$keterangan, $mulai, $selesai]) {
            if (HariLibur::query()->where('keterangan', $keterangan)->exists()) {
                $this->command?->line("  Lewati hari libur {$keterangan}: sudah ada.");

                continue;
            }

            $layananLibur->simpan(['mulai' => $mulai, 'selesai' => $selesai, 'keterangan' => $keterangan]);
        }
    }

    /**
     * Relatif terhadap hari ini supaya selalu terlihat di riwayat (bulan lalu) dan di daftar mendatang.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function hariLibur(): array
    {
        $sabtu = now()->subMonthNoOverflow()->modify('second saturday of this month');
        $semester = now()->addWeeks(2)->startOfWeek();

        return [
            ['Pulang bulanan', $sabtu->format('Y-m-d'), $sabtu->addDay()->format('Y-m-d')],
            ['Libur akhir semester', $semester->format('Y-m-d'), $semester->addDays(13)->format('Y-m-d')],
        ];
    }
}
