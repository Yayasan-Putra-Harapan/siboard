<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kategori_pelanggaran', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('tingkat', 20)->comment('ringan, sedang, berat');
            $table->unsignedSmallInteger('poin');
            $table->text('keterangan')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('pelanggaran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('siswa_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('kategori_pelanggaran_id')->constrained('kategori_pelanggaran')->restrictOnDelete();
            $table->date('tanggal');
            $table->unsignedSmallInteger('poin')->comment('Salinan poin kategori saat dicatat');
            $table->text('deskripsi')->nullable();
            $table->string('status_pembinaan', 20)->default('belum')->comment('belum, proses, selesai');
            $table->foreignId('dicatat_oleh')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['siswa_id', 'tanggal']);
            $table->index('tanggal');
        });

        Schema::create('pembinaan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pelanggaran_id')->constrained('pelanggaran')->cascadeOnDelete();
            $table->date('tanggal');
            $table->text('tindakan');
            $table->text('catatan')->nullable();
            $table->foreignId('ditangani_oleh')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pembinaan');
        Schema::dropIfExists('pelanggaran');
        Schema::dropIfExists('kategori_pelanggaran');
    }
};
