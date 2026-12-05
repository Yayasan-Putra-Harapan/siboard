<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gedung', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama');
            $table->string('jenis', 20)->comment('asrama, sekolah, masjid, kantor, lainnya');
            $table->char('peruntukan', 1)->nullable()->comment('Khusus asrama: L / P. NULL = campur/tidak berlaku');
            $table->text('keterangan')->nullable();
            // Format: [[lat, lng], [lat, lng], ...] (urutan Leaflet), minimal 3 titik, TANPA titik penutup.
            // Dipakai geofencing presensi (ray casting). Jangan tertukar dengan GeoJSON yang memakai [lng, lat].
            $table->json('poligon')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('gedung_musyrif', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gedung_id')->constrained('gedung')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['gedung_id', 'user_id']);
        });

        Schema::create('kamar', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gedung_id')->constrained('gedung')->restrictOnDelete();
            $table->string('nama', 50);
            $table->unsignedSmallInteger('lantai')->nullable();
            $table->unsignedSmallInteger('kapasitas')->default(4);
            $table->text('keterangan')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['gedung_id', 'nama']);
        });

        Schema::create('penghuni_kamar', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kamar_id')->constrained('kamar')->restrictOnDelete();
            // restrict (bukan cascade): MySQL melarang aksi CASCADE/SET NULL pada kolom dasar generated column
            // penghuni_aktif. Akun yang punya riwayat penghuni dinonaktifkan, bukan dihapus.
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('no_kasur', 10)->nullable();
            $table->date('tanggal_masuk');
            $table->date('tanggal_keluar')->nullable()->comment('NULL = masih menghuni');
            $table->string('alasan_keluar')->nullable()->comment('pindah kamar, lulus, keluar asrama, ...');
            $table->text('keterangan')->nullable();
            // Satu siswa hanya boleh punya SATU penempatan aktif. MySQL tidak punya partial unique index,
            // jadi dipakai kolom tersimpan yang bernilai user_id saat aktif dan NULL saat sudah keluar.
            $table->unsignedBigInteger('penghuni_aktif')->nullable()
                ->storedAs('IF(tanggal_keluar IS NULL, user_id, NULL)')
                ->unique();
            $table->timestamps();

            $table->index(['kamar_id', 'tanggal_keluar']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penghuni_kamar');
        Schema::dropIfExists('kamar');
        Schema::dropIfExists('gedung_musyrif');
        Schema::dropIfExists('gedung');
    }
};
