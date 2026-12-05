<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kunjungan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('siswa_id')->constrained('users')->restrictOnDelete();
            $table->string('nama_pengunjung');
            $table->string('hubungan', 30)->comment('ayah, ibu, wali, saudara, lainnya');
            $table->string('no_hp', 20)->nullable();
            $table->unsignedTinyInteger('jumlah_orang')->default(1);
            $table->dateTime('jadwal');
            $table->string('status', 20)->default('dijadwalkan')->comment('dijadwalkan, berlangsung, selesai, batal');
            $table->dateTime('check_in_at')->nullable();
            $table->dateTime('check_out_at')->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('dicatat_oleh')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['jadwal', 'status']);
        });

        Schema::create('catatan_kesehatan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('siswa_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('tanggal');
            $table->text('keluhan');
            $table->decimal('suhu', 4, 1)->nullable()->comment('Derajat Celsius');
            $table->text('tindakan')->nullable();
            $table->string('status', 20)->default('observasi')->comment('observasi, istirahat, dirujuk, sembuh');
            $table->foreignId('dicatat_oleh')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['siswa_id', 'tanggal']);
            $table->index('status');
        });

        Schema::create('pengumuman', function (Blueprint $table) {
            $table->id();
            $table->string('judul');
            $table->text('isi');
            $table->json('target_role')->nullable()->comment('Daftar role penerima. NULL / [] = semua pengguna');
            $table->boolean('disematkan')->default(false);
            $table->dateTime('terbit_at')->nullable()->comment('NULL = draf');
            $table->foreignId('penulis_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('terbit_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengumuman');
        Schema::dropIfExists('catatan_kesehatan');
        Schema::dropIfExists('kunjungan');
    }
};
