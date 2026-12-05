<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cermin Master Data hanya menyimpan kolom yang dipakai untuk mencari, memfilter, mengurutkan, dan
 * logika SiBoard (kesepakatan dengan tim Master Data, 2026-12-03):
 *
 *   users  : master_*_id, name, nomor_induk, jenis_kelamin, status_master (+ is_active, synced_at)
 *   gedung : master_bangunan_id, kode, nama
 *
 * Kolom yang hanya ditampilkan (email, username, unit, nomor HP akun Master Data; unit bangunan)
 * tidak disimpan lagi. Datanya diambil dari API Master Data saat dibutuhkan (ProfilMasterPengguna).
 * Akun lokal tetap menyimpan email dan nomor HP-nya sendiri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->comment('Hanya akun lokal. Akun Master Data: NULL (email ada di Master Data)')->change();
            $table->string('no_hp', 25)->nullable()->comment('Hanya akun lokal. Akun Master Data: NULL (nomor HP ada di Master Data)')->change();
        });

        DB::table('users')->whereNotNull('master_user_id')->update(['email' => null, 'no_hp' => null]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'unit_kode', 'unit_nama']);
        });

        Schema::table('gedung', function (Blueprint $table) {
            $table->dropColumn('unit_kode');
        });
    }

    /**
     * Kolom dikembalikan kosong; isinya tidak bisa dipulihkan dan email/username/unit akun Master Data
     * tidak lagi diisi sinkronisasi.
     */
    public function down(): void
    {
        Schema::table('gedung', function (Blueprint $table) {
            $table->string('unit_kode', 20)->nullable()->after('nama')->comment('kode_unit pemilik bangunan di Master Data');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->unique()->after('name')
                ->comment('Username login Master Data: NISN (siswa), NIP/NUPTK/NIK (pegawai)');
            $table->string('unit_kode', 20)->nullable()->after('no_hp')->comment('kode_unit di Master Data');
            $table->string('unit_nama', 100)->nullable()->after('unit_kode');
        });

        // Email wajib lagi: akun Master Data diberi alamat pengganti yang unik.
        DB::table('users')->whereNull('email')->update(['email' => DB::raw("CONCAT('master-', COALESCE(master_user_id, id), '@siboard.invalid')")]);

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable(false)->comment('')->change();
            $table->string('no_hp', 25)->nullable()->comment('')->change();
        });
    }
};
