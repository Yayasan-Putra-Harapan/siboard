<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Produksi: hanya admin lokal pertama (ADMIN_AWAL_* di .env). Data siswa, pegawai, dan gedung
     * datang dari sinkronisasi Master Data, bukan dari seeder.
     * Selain produksi: data demo lengkap (AsramaDemoSeeder, termasuk admin demo).
     */
    public function run(): void
    {
        $this->call(app()->isProduction() ? AdminSeeder::class : AsramaDemoSeeder::class);
    }
}
