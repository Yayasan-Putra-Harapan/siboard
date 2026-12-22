<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\DataDemo;
use Illuminate\Database\Seeder;

/**
 * Data demo SiBoard lengkap, untuk lokal, staging, dan presentasi. Ditolak di produksi.
 *
 *   php artisan migrate:fresh --seed     (lewat DatabaseSeeder)
 *
 * Urutannya mengikuti cara data masuk di dunia nyata:
 *
 * | # | Seeder                     | Isi                                                                    |
 * |---|----------------------------|------------------------------------------------------------------------|
 * | 1 | AdminSeeder                | admin lokal admin@siboard.test (satu-satunya akun lokal)               |
 * | 2 | MasterDataDemoSeeder       | siswa, pegawai, bangunan lewat sinkronisasi fixture Master Data;       |
 * |   |                            | Hasan Basri dinaikkan jadi pengelola                                   |
 * | 3 | GedungKamarDemoSeeder      | masjid & kantor lokal, area asrama, musyrif binaan, kamar, penempatan  |
 * | 4 | SesiPresensiDemoSeeder     | sesi kegiatan siswa asrama + hari libur                                |
 * | 5 | AktivitasAsramaDemoSeeder  | izin, dispensasi, kesehatan, pelanggaran, kunjungan, pengumuman        |
 * | 6 | PresensiDemoSeeder         | riwayat presensi sampai saat seed + koreksi                            |
 *
 * Semua (kecuali riwayat presensi yang dimasukkan massal) dibuat lewat Service aplikasi, jadi data
 * demo selalu lolos aturan bisnis yang berlaku. Bila aturan berubah dan seeder gagal, perbaiki seeder-nya,
 * bukan aturannya. Waktu kejadian relatif terhadap saat seed, jadi data selalu tampak "baru".
 */
class AsramaDemoSeeder extends Seeder
{
    use DataDemo;

    public function run(): void
    {
        $this->pastikanBukanProduksi();

        fake()->seed(2026);

        $this->call([
            AdminSeeder::class,
            MasterDataDemoSeeder::class,
            GedungKamarDemoSeeder::class,
            SesiPresensiDemoSeeder::class,
            AktivitasAsramaDemoSeeder::class,
            PresensiDemoSeeder::class,
        ]);
    }
}
