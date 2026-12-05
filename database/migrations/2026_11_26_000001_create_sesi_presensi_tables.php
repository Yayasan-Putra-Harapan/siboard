<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sesi presensi (PLAN 4.2 & 4.14 g): jendela waktu yang diatur admin/pengelola. Presensi hanya
 * diterima saat jendela sesi dibuka dan dari dalam area (poligon) salah satu gedung sahnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sesi_presensi', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100)->comment('Mis. Sesi Pagi, Subuh Berjamaah, Apel Malam Putri');
            $table->json('kategori')->comment('Kategori presensi yang wajib hadir: ["siswa"] / ["guru","karyawan"]');
            $table->json('hari')->comment('Hari berlaku ISO-8601: 1 = Senin ... 7 = Minggu');
            $table->time('jam_mulai')->comment('Jendela dibuka');
            $table->time('jam_selesai')->comment('Jendela ditutup; v1 tidak melewati tengah malam');
            $table->time('batas_tepat_waktu')->nullable()->comment('Lewat jam ini = terlambat. NULL = tidak ada keterlambatan');
            $table->char('peruntukan', 1)->nullable()->comment('Khusus sesi siswa: L / P / NULL (semua)');
            $table->text('keterangan')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'jam_mulai']);
        });

        Schema::create('gedung_sesi_presensi', function (Blueprint $table) {
            $table->foreignId('sesi_presensi_id')->constrained('sesi_presensi')->cascadeOnDelete();
            $table->foreignId('gedung_id')->constrained('gedung')->restrictOnDelete();

            $table->primary(['sesi_presensi_id', 'gedung_id']);
            $table->index('gedung_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gedung_sesi_presensi');
        Schema::dropIfExists('sesi_presensi');
    }
};
