<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Dispensasi massal: semua izin dari satu pencatatan berbagi kode kelompok yang sama. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('izin', function (Blueprint $table) {
            $table->uuid('kelompok')->nullable()->after('catatan_kesehatan_id')->index()
                ->comment('Kode dispensasi massal; NULL untuk izin perorangan');
        });
    }

    public function down(): void
    {
        Schema::table('izin', fn (Blueprint $table) => $table->dropColumn('kelompok'));
    }
};
