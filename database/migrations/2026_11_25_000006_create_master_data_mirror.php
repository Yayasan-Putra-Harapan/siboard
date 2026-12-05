<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel cermin Master Data (MDM).
 *
 * `users` dan `gedung` menjadi salinan BACA-SAJA dari users/bangunan di Master Data, dikunci dengan ID
 * master. Kolom identitas diisi sinkronisasi dan tidak boleh diubah di SiBoard; kolom milik SiBoard
 * (role, kategori, poligon, peruntukan, ...) tetap dikelola di sini. Baris dengan ID master NULL adalah
 * data lokal (akun admin sistem, gedung yang tidak tercatat di Master Data).
 *
 * external_id (rancangan awal) diganti master_user_id yang bertipe sama dengan users.id di Master Data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('master_user_id')->nullable()->unique()->after('id')
                ->comment('users.id di Master Data. NULL = akun lokal SiBoard');
            $table->unsignedBigInteger('master_siswa_id')->nullable()->unique()->after('master_user_id')
                ->comment('siswa.id di Master Data');
            $table->unsignedBigInteger('master_karyawan_id')->nullable()->unique()->after('master_siswa_id')
                ->comment('karyawan.id di Master Data');
            $table->string('username', 50)->nullable()->unique()->after('name')
                ->comment('Username login Master Data: NISN (siswa), NIP/NUPTK/NIK (pegawai)');
            $table->string('unit_kode', 20)->nullable()->after('no_hp')->comment('kode_unit di Master Data');
            $table->string('unit_nama', 100)->nullable()->after('unit_kode');
            $table->string('status_master', 20)->nullable()->after('is_active')
                ->comment('aktif, lulus, mutasi, keluar, nonaktif, dihapus, di_luar_cakupan');
            $table->timestamp('synced_at')->nullable()->after('status_master')->comment('Terakhir disalin dari Master Data');
        });

        // Nilai external_id yang sempat diisi manual adalah users.id di Master Data.
        DB::table('users')
            ->whereNotNull('external_id')
            ->whereRaw("external_id REGEXP '^[0-9]+$'")
            ->update(['master_user_id' => DB::raw('CAST(external_id AS UNSIGNED)')]);

        Schema::table('users', function (Blueprint $table) {
            // Akun Master Data masuk lewat /auth/login master, jadi tidak menyimpan kata sandi di SiBoard.
            $table->string('password')->nullable()->change();
            // Sama dengan karyawan.telepon di Master Data.
            $table->string('no_hp', 25)->nullable()->change();
            $table->string('nomor_induk', 30)->nullable()
                ->comment('NISN (siswa) atau NIP/NUPTK (pegawai). Akun Master Data: disalin dari master')
                ->change();

            $table->dropUnique(['external_id']);
            $table->dropColumn('external_id');
        });

        Schema::table('gedung', function (Blueprint $table) {
            $table->unsignedBigInteger('master_bangunan_id')->nullable()->unique()->after('id')
                ->comment('bangunan.id di Master Data. NULL = gedung lokal (mis. masjid yang tidak tercatat)');
            $table->string('unit_kode', 20)->nullable()->after('nama')->comment('kode_unit pemilik bangunan di Master Data');
            $table->timestamp('synced_at')->nullable()->after('is_active');
        });

        Schema::table('gedung', function (Blueprint $table) {
            // Sama dengan bangunan.kode_bangunan di Master Data.
            $table->string('kode', 30)->change();
        });

        Schema::create('sinkronisasi_master', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->default('berjalan')->comment('berjalan, sukses, gagal');
            $table->string('sumber', 10)->comment('http / fake');
            $table->string('pemicu', 20)->comment('manual (tombol), jadwal, perintah (artisan), seeder');
            $table->foreignId('dipicu_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->json('bagian')->comment('["pengguna", "gedung"]');
            $table->json('ringkasan')->nullable()->comment('Jumlah dibuat/diperbarui/dinonaktifkan/konflik per bagian');
            $table->text('pesan')->nullable();
            $table->dateTime('mulai_at');
            $table->dateTime('selesai_at')->nullable();
            $table->timestamps();

            $table->index('mulai_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sinkronisasi_master');

        Schema::table('gedung', function (Blueprint $table) {
            $table->dropUnique(['master_bangunan_id']);
            $table->dropColumn(['master_bangunan_id', 'unit_kode', 'synced_at']);
            $table->string('kode', 20)->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('external_id', 64)->nullable()->unique()->after('is_active')
                ->comment('ID di master data Core Platform (diisi saat sinkronisasi)');
        });

        DB::table('users')->whereNotNull('master_user_id')->update(['external_id' => DB::raw('master_user_id')]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['master_user_id']);
            $table->dropUnique(['master_siswa_id']);
            $table->dropUnique(['master_karyawan_id']);
            $table->dropUnique(['username']);
            $table->dropColumn([
                'master_user_id', 'master_siswa_id', 'master_karyawan_id', 'username',
                'unit_kode', 'unit_nama', 'status_master', 'synced_at',
            ]);
            $table->string('no_hp', 20)->nullable()->change();
            $table->string('nomor_induk', 30)->nullable()->comment('NIS untuk siswa, NIP/NIY untuk guru & karyawan')->change();
            // Akun tanpa kata sandi (dari Master Data) tidak bisa dikembalikan ke NOT NULL.
            $table->string('password')->nullable()->change();
        });
    }
};
