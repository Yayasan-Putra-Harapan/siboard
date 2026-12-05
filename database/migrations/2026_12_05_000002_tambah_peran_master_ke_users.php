<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sejak Master Data punya peran pegawai `musyrif` (2026-12-05), peran guru/karyawan/musyrif/siswa
 * di SiBoard selalu mengikuti Master Data. `peran_master` menyimpan peran turunan itu (diisi setiap
 * sinkronisasi) supaya akun yang dinaikkan admin menjadi pengelola/admin bisa dikembalikan ke
 * peran Master Data-nya. NULL untuk akun lokal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('peran_master', 20)->nullable()->after('role')
                ->comment('Peran turunan Master Data: siswa, guru, karyawan, musyrif. NULL = akun lokal');
        });

        // Perkiraan awal; sinkronisasi berikutnya mengisi nilai yang pasti.
        DB::table('users')
            ->whereNotNull('master_user_id')
            ->whereIn('role', ['siswa', 'guru', 'karyawan', 'musyrif'])
            ->update(['peran_master' => DB::raw('role')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('peran_master');
        });
    }
};
