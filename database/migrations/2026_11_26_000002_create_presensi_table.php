<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Presensi GPS (PLAN 4.2): satu baris per kejadian presensi yang LOLOS validasi server. Status izin,
 * sakit, alpa tidak disimpan di sini (dihitung StatusKehadiran), supaya tabel ini hanya berisi titik
 * GPS nyata yang menjadi masukan deteksi anomali.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presensi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('sesi_presensi_id')->constrained('sesi_presensi')->restrictOnDelete();
            $table->foreignId('gedung_id')->nullable()->comment('Poligon tempat titik terdeteksi')
                ->constrained('gedung')->restrictOnDelete();
            $table->date('tanggal')->comment('Tanggal lokal (APP_TIMEZONE)');
            $table->dateTime('waktu')->comment('Waktu SERVER saat diterima: dasar status & jendela mingguan');
            $table->dateTime('waktu_perangkat')->nullable()->comment('GeolocationPosition.timestamp, untuk diagnosis');
            // DOUBLE, bukan DECIMAL: pembulatan menghapus variasi kecil yang justru menjadi fitur deteksi.
            $table->double('latitude');
            $table->double('longitude');
            $table->double('akurasi')->nullable()->comment('coords.accuracy, meter');
            $table->string('status', 20)->comment('tepat_waktu / terlambat / hadir (sesi tanpa batas)');
            $table->string('user_agent', 500)->nullable()->comment('Audit. IP tidak disimpan');
            $table->timestamps();

            $table->unique(['user_id', 'sesi_presensi_id', 'tanggal'], 'presensi_sekali_per_sesi');
            $table->index('waktu');
            $table->index(['tanggal', 'sesi_presensi_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presensi');
    }
};
