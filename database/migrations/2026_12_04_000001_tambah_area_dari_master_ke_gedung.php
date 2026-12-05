<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sejak 2026-12-04 Master Data menyimpan batas bangunan (`bangunan.area`, GeoJSON Polygon). Area itu
 * disinkronkan ke `gedung.poligon` (dikonversi ke [[lat, lng], ...]). Kolom ini menandai asal poligon:
 *
 *   true  = poligon mengikuti area bangunan di Master Data; tidak bisa diubah di SiBoard.
 *   false = poligon digambar di SiBoard (gedung lokal, atau bangunan yang area-nya belum diisi di Master Data).
 *
 * Tidak perlu memindahkan data: semua poligon yang ada saat ini digambar di SiBoard. Sinkronisasi
 * berikutnya mengambil alih poligon gedung yang bangunannya sudah punya area di Master Data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gedung', function (Blueprint $table) {
            $table->boolean('area_dari_master')->default(false)->after('poligon')
                ->comment('true = poligon mengikuti bangunan.area Master Data (baca-saja di SiBoard)');
        });
    }

    public function down(): void
    {
        Schema::table('gedung', function (Blueprint $table) {
            $table->dropColumn('area_dari_master');
        });
    }
};
