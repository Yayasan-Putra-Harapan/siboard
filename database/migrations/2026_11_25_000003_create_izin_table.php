<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('izin', function (Blueprint $table) {
            $table->id();
            $table->foreignId('siswa_id')->constrained('users')->restrictOnDelete();
            $table->string('jenis', 20)->comment('keluar, pulang, sakit');
            $table->text('alasan');
            $table->string('tujuan')->nullable();
            $table->string('penjemput')->nullable()->comment('Untuk izin pulang');
            $table->dateTime('mulai');
            $table->dateTime('rencana_kembali');
            $table->string('status', 20)->default('diajukan')
                ->comment('diajukan, disetujui, ditolak, dibatalkan, keluar, kembali');
            $table->foreignId('diajukan_oleh')->constrained('users')->restrictOnDelete();
            $table->foreignId('diproses_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diproses_at')->nullable();
            $table->text('catatan_petugas')->nullable();
            $table->dateTime('keluar_at')->nullable();
            $table->dateTime('kembali_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index(['siswa_id', 'mulai']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('izin');
    }
};
