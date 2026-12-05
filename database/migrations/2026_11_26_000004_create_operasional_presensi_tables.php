<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operasional presensi (PLAN 4.14 d & g): hari libur, koreksi manual petugas, dan tautan izin sakit
 * yang dibuat dari catatan kesehatan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hari_libur', function (Blueprint $table) {
            $table->id();
            $table->date('mulai');
            $table->date('selesai')->comment('Sama dengan mulai untuk libur satu hari');
            $table->string('keterangan');
            $table->json('kategori')->comment('Kategori presensi yang libur: ["siswa"], ["guru","karyawan"], ...');
            $table->timestamps();

            $table->index(['mulai', 'selesai']);
        });

        Schema::create('koreksi_kehadiran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('sesi_presensi_id')->constrained('sesi_presensi')->restrictOnDelete();
            $table->date('tanggal');
            $table->string('status', 20)->comment('hadir / izin / sakit / alpa');
            $table->text('alasan');
            $table->foreignId('dicatat_oleh')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'sesi_presensi_id', 'tanggal'], 'koreksi_sekali_per_sesi');
            $table->index(['tanggal', 'sesi_presensi_id']);
        });

        Schema::table('izin', function (Blueprint $table) {
            $table->foreignId('catatan_kesehatan_id')->nullable()->after('bukti_path')
                ->comment('Izin sakit yang diberikan petugas dari catatan kesehatan')
                ->constrained('catatan_kesehatan')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('izin', fn (Blueprint $table) => $table->dropConstrainedForeignId('catatan_kesehatan_id'));
        Schema::dropIfExists('koreksi_kehadiran');
        Schema::dropIfExists('hari_libur');
    }
};
