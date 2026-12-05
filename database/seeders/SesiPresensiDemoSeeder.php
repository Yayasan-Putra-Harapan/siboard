<?php

namespace Database\Seeders;

use App\Models\Gedung;
use App\Models\SesiPresensi;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Sesi presensi contoh (PLAN 4.14 j langkah 1). Jam & lokasi riil perlu dikonfirmasi ke pengelola
 * asrama. Dipanggil AsramaDemoSeeder, dan boleh dijalankan sendiri di database yang sudah berisi:
 *
 *   php artisan db:seed --class=SesiPresensiDemoSeeder
 *
 * Aman diulang: sesi yang namanya sudah ada tidak diubah. Lokasi dicari dari kode gedung demo;
 * gedung yang tidak ada dilewati. Kantor Yayasan sengaja belum punya area (contoh peringatan).
 */
class SesiPresensiDemoSeeder extends Seeder
{
    private const SETIAP_HARI = [1, 2, 3, 4, 5, 6, 7];

    /** nama, peserta, peruntukan, hari, buka, tutup, batas tepat waktu, kode gedung, keterangan */
    private const SESI = [
        ['Subuh Berjamaah', ['siswa'], null, self::SETIAP_HARI, '04:15', '05:00', '04:30', ['MSJ'], 'Sholat subuh berjamaah di masjid.'],
        ['Maghrib Berjamaah', ['siswa'], null, self::SETIAP_HARI, '17:50', '18:30', '18:05', ['MSJ'], null],
        ['Isya Berjamaah', ['siswa'], null, self::SETIAP_HARI, '19:10', '19:45', '19:20', ['MSJ'], null],
        ['Apel Malam Putra', ['siswa'], 'L', self::SETIAP_HARI, '21:00', '21:30', '21:10', ['GDG-ASR-PA'], 'Apel dan hitung penghuni di asrama putra.'],
        ['Apel Malam Putri', ['siswa'], 'P', self::SETIAP_HARI, '21:00', '21:30', '21:10', ['GDG-ASR-PI'], 'Apel dan hitung penghuni di asrama putri.'],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('SesiPresensiDemoSeeder berisi data contoh dan tidak boleh dijalankan di produksi.');
        }

        foreach (self::SESI as [$nama, $kategori, $peruntukan, $hari, $mulai, $selesai, $batas, $kodeGedung, $keterangan]) {
            if (SesiPresensi::query()->where('nama', $nama)->exists()) {
                $this->command?->line("  Lewati {$nama}: sudah ada.");

                continue;
            }

            $gedung = Gedung::query()->whereIn('kode', $kodeGedung)->pluck('id')->all();
            if ($gedung === []) {
                $this->command?->warn("  Lewati {$nama}: gedung ".implode(', ', $kodeGedung).' tidak ditemukan.');

                continue;
            }

            SesiPresensi::query()->create([
                'nama' => $nama,
                'kategori' => $kategori,
                'peruntukan' => $peruntukan,
                'hari' => $hari,
                'jam_mulai' => $mulai,
                'jam_selesai' => $selesai,
                'batas_tepat_waktu' => $batas,
                'keterangan' => $keterangan,
                'is_active' => true,
            ])->gedung()->sync($gedung);
        }
    }
}
