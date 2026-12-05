<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Selama Core Platform (Paket A) belum menyediakan master data & SSO, data guru/karyawan/siswa
 * disimpan lokal di tabel users. external_id disiapkan untuk sinkronisasi dengan master data pusat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('siswa')->after('email')->index()
                ->comment('Hak akses: admin, pengelola, musyrif, guru, karyawan, siswa');
            $table->string('kategori', 20)->nullable()->after('role')->index()
                ->comment('Kategori presensi: guru, karyawan, siswa. NULL = tidak ikut presensi');
            $table->string('nomor_induk', 30)->nullable()->unique()->after('kategori')
                ->comment('NIS untuk siswa, NIP/NIY untuk guru & karyawan');
            $table->char('jenis_kelamin', 1)->nullable()->after('nomor_induk')->comment('L / P');
            $table->string('no_hp', 20)->nullable()->after('jenis_kelamin');
            $table->boolean('is_active')->default(true)->after('no_hp');
            $table->string('external_id', 64)->nullable()->unique()->after('is_active')
                ->comment('ID di master data Core Platform (diisi saat sinkronisasi)');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['nomor_induk']);
            $table->dropUnique(['external_id']);
            $table->dropIndex(['role']);
            $table->dropIndex(['kategori']);
            $table->dropColumn(['role', 'kategori', 'nomor_induk', 'jenis_kelamin', 'no_hp', 'is_active', 'external_id']);
        });
    }
};
