<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Foto bukti izin (wajib untuk pengajuan baru; NULL hanya untuk izin yang dibuat sebelum aturan ini). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('izin', function (Blueprint $table) {
            $table->string('bukti_path')->nullable()->after('penjemput')->comment('Path di disk privat (local)');
        });
    }

    public function down(): void
    {
        Schema::table('izin', fn (Blueprint $table) => $table->dropColumn('bukti_path'));
    }
};
