<?php

use App\Http\Controllers\Api\V1\AuthApiController;
use App\Http\Controllers\Api\V1\GedungApiController;
use App\Http\Controllers\Api\V1\Integrasi\ParentAppApiController;
use App\Http\Controllers\Api\V1\IzinApiController;
use App\Http\Controllers\Api\V1\KamarApiController;
use App\Http\Controllers\Api\V1\KesehatanApiController;
use App\Http\Controllers\Api\V1\KunjunganApiController;
use App\Http\Controllers\Api\V1\PantauPresensiApiController;
use App\Http\Controllers\Api\V1\PelanggaranApiController;
use App\Http\Controllers\Api\V1\PenggunaApiController;
use App\Http\Controllers\Api\V1\PengumumanApiController;
use App\Http\Controllers\Api\V1\PresensiApiController;
use App\Http\Controllers\Api\V1\SesiPresensiApiController;
use App\Http\Controllers\Api\V1\SiswaApiController;
use App\Http\Controllers\Api\V1\UmumApiController;
use App\Services\Asrama\AlurIzin;
use App\Services\Asrama\LayananKunjungan;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| SiBoard REST API v1 (token Sanctum)
|--------------------------------------------------------------------------
| Untuk aplikasi mobile, Parent App, dan sistem lain. Antarmuka web SiBoard sendiri memakai
| routes/web.php (Inertia). Logika keduanya sama: app/Services.
|
| Semua endpoint (kecuali login) memakai header: Authorization: Bearer <token>
| Respons: resource tunggal {"data": {...}}, daftar {"data": [...], "links": {...}, "meta": {...}},
| aksi {"message": "...", "data": {...}}, error {"message": "...", "errors": {...}} (422) / {"message"} (401/403/404/409).
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    /* ------------------------------------------------------------------ integrasi sistem (token aplikasi, bukan akun) */
    Route::prefix('integrasi')->name('integrasi.')->middleware('throttle:120,1')->group(function () {
        // Parent App (orang tua): baca-saja, tanpa koordinat GPS. Token: PARENT_APP_TOKEN.
        Route::get('presensi', [ParentAppApiController::class, 'presensi'])->middleware('integrasi:parent_app')->name('parent.presensi');
    });

    Route::post('auth/login', [AuthApiController::class, 'login'])->middleware('throttle:login')->name('auth.login');

    Route::middleware(['auth:sanctum', 'aktif'])->group(function () {
        Route::get('auth/me', [AuthApiController::class, 'me'])->name('auth.me');
        Route::get('auth/profil-master', [AuthApiController::class, 'profilMaster'])->name('auth.profil-master');
        Route::post('auth/logout', [AuthApiController::class, 'logout'])->name('auth.logout');
        Route::put('auth/profil', [AuthApiController::class, 'profil'])->name('auth.profil');
        Route::put('auth/password', [AuthApiController::class, 'password'])->name('auth.password');

        Route::get('referensi', [UmumApiController::class, 'referensi'])->name('referensi');
        Route::get('dasbor', [UmumApiController::class, 'dasbor'])->name('dasbor');

        // Presensi mandiri: akun yang punya kategori presensi (siswa, guru, karyawan, musyrif).
        Route::middleware('can:presensi-mandiri')->group(function () {
            Route::get('presensi/hari-ini', [PresensiApiController::class, 'hariIni'])->name('presensi.hari-ini');
            Route::get('presensi/riwayat', [PresensiApiController::class, 'riwayat'])->name('presensi.riwayat');
            Route::post('presensi', [PresensiApiController::class, 'store'])->middleware('throttle:10,1')->name('presensi.store');
        });

        /* ------------------------------------------------------------------ admin */
        Route::middleware('role:admin')->group(function () {
            Route::apiResource('pengguna', PenggunaApiController::class)->parameters(['pengguna' => 'pengguna']);

            // Sinkronisasi tabel cermin dari Master Data (pengguna & gedung).
            Route::get('sinkronisasi', [PenggunaApiController::class, 'sinkronisasi'])->name('sinkronisasi.index');
            Route::post('sinkronisasi', [PenggunaApiController::class, 'sinkronkan'])->middleware('throttle:6,1')->name('sinkronisasi.store');
        });

        /* ------------------------------------------------------------------ admin & pengelola */
        Route::middleware('role:admin,pengelola')->group(function () {
            Route::apiResource('gedung', GedungApiController::class);
            Route::put('gedung/{gedung}/area', [GedungApiController::class, 'simpanArea'])->name('gedung.area');

            Route::apiResource('kamar', KamarApiController::class)->only(['store', 'update', 'destroy']);
            Route::post('kamar/{kamar}/penghuni', [KamarApiController::class, 'tempatkan'])->name('penghuni.store');
            Route::patch('penghuni/{penghuni}/pindah', [KamarApiController::class, 'pindah'])->name('penghuni.pindah');
            Route::patch('penghuni/{penghuni}/keluar', [KamarApiController::class, 'keluar'])->name('penghuni.keluar');

            Route::get('kategori-pelanggaran', [PelanggaranApiController::class, 'kategori'])->name('kategori-pelanggaran.index');
            Route::post('kategori-pelanggaran', [PelanggaranApiController::class, 'simpanKategori'])->name('kategori-pelanggaran.store');
            Route::put('kategori-pelanggaran/{kategori}', [PelanggaranApiController::class, 'perbaruiKategori'])->name('kategori-pelanggaran.update');
            Route::delete('kategori-pelanggaran/{kategori}', [PelanggaranApiController::class, 'hapusKategori'])->name('kategori-pelanggaran.destroy');
            Route::delete('pelanggaran/{pelanggaran}', [PelanggaranApiController::class, 'destroy'])->whereNumber('pelanggaran')->name('pelanggaran.destroy');

            Route::apiResource('pengumuman', PengumumanApiController::class)
                ->except('show')
                ->parameters(['pengumuman' => 'pengumuman']);

            Route::get('opsi/musyrif', [UmumApiController::class, 'opsiMusyrif'])->name('opsi.musyrif');
            Route::get('opsi/siswa-tanpa-kamar', [UmumApiController::class, 'opsiSiswaTanpaKamar'])->name('opsi.siswa-tanpa-kamar');
            Route::get('opsi/kamar-tersedia', [UmumApiController::class, 'opsiKamarTersedia'])->name('opsi.kamar-tersedia');

            // Sesi presensi: jendela waktu & lokasi sah.
            Route::get('presensi/sesi', [SesiPresensiApiController::class, 'index'])->name('presensi.sesi.index');
            Route::post('presensi/sesi', [SesiPresensiApiController::class, 'store'])->name('presensi.sesi.store');
            Route::put('presensi/sesi/{sesi}', [SesiPresensiApiController::class, 'update'])->name('presensi.sesi.update');
            Route::delete('presensi/sesi/{sesi}', [SesiPresensiApiController::class, 'destroy'])->name('presensi.sesi.destroy');
            Route::get('presensi/hari-libur', [PantauPresensiApiController::class, 'hariLibur'])->name('presensi.hari-libur.index');
            Route::post('presensi/hari-libur', [PantauPresensiApiController::class, 'simpanLibur'])->name('presensi.hari-libur.store');
            Route::put('presensi/hari-libur/{libur}', [PantauPresensiApiController::class, 'perbaruiLibur'])->name('presensi.hari-libur.update');
            Route::delete('presensi/hari-libur/{libur}', [PantauPresensiApiController::class, 'hapusLibur'])->name('presensi.hari-libur.destroy');
            Route::get('opsi/gedung-presensi', [SesiPresensiApiController::class, 'opsiGedung'])->name('opsi.gedung-presensi');
        });

        /* ------------------------------------------------------------------ petugas asrama (admin, pengelola, musyrif) */
        Route::middleware('role:admin,pengelola,musyrif')->group(function () {
            Route::get('kamar', [KamarApiController::class, 'index'])->name('kamar.index');

            Route::post('izin/dispensasi', [IzinApiController::class, 'dispensasi'])->name('izin.dispensasi');

            Route::get('presensi/pantau', [PantauPresensiApiController::class, 'pantau'])->name('presensi.pantau');
            Route::put('presensi/koreksi', [PantauPresensiApiController::class, 'koreksi'])->name('presensi.koreksi.store');
            Route::delete('presensi/koreksi/{koreksi}', [PantauPresensiApiController::class, 'hapusKoreksi'])->name('presensi.koreksi.destroy');
            Route::get('presensi/rekap', [PantauPresensiApiController::class, 'rekap'])->name('presensi.rekap');
            Route::get('kamar/{kamar}', [KamarApiController::class, 'show'])->name('kamar.show');

            Route::get('siswa', [SiswaApiController::class, 'index'])->name('siswa.index');

            Route::get('pelanggaran', [PelanggaranApiController::class, 'index'])->name('pelanggaran.index');
            Route::get('pelanggaran/poin-tertinggi', [PelanggaranApiController::class, 'poinTertinggi'])->name('pelanggaran.poin-tertinggi');
            Route::post('pelanggaran', [PelanggaranApiController::class, 'store'])->name('pelanggaran.store');
            Route::post('pelanggaran/{pelanggaran}/pembinaan', [PelanggaranApiController::class, 'bina'])->name('pembinaan.store');

            Route::apiResource('kunjungan', KunjunganApiController::class)->only(['index', 'store', 'update']);
            Route::patch('kunjungan/{kunjungan}/{aksi}', [KunjunganApiController::class, 'proses'])
                ->whereIn('aksi', LayananKunjungan::AKSI)
                ->name('kunjungan.proses');

            Route::apiResource('kesehatan', KesehatanApiController::class)
                ->only(['index', 'store', 'update'])
                ->parameters(['kesehatan' => 'catatan']);

            Route::get('opsi/siswa', [UmumApiController::class, 'opsiSiswa'])->name('opsi.siswa');
            Route::get('opsi/gedung-asrama', [UmumApiController::class, 'opsiGedungAsrama'])->name('opsi.gedung-asrama');
            Route::get('opsi/kategori-pelanggaran', [UmumApiController::class, 'opsiKategoriPelanggaran'])->name('opsi.kategori-pelanggaran');
        });

        /* ------------------------------------------------------------------ petugas + siswa (siswa: miliknya sendiri) */
        Route::middleware('role:admin,pengelola,musyrif,siswa')->group(function () {
            Route::get('izin', [IzinApiController::class, 'index'])->name('izin.index');
            Route::post('izin', [IzinApiController::class, 'store'])->name('izin.store');
            Route::get('izin/{izin}/bukti', [IzinApiController::class, 'bukti'])->whereNumber('izin')->name('izin.bukti');
            Route::post('izin/{izin}', [IzinApiController::class, 'update'])->whereNumber('izin')->name('izin.update');
            Route::patch('izin/{izin}/{aksi}', [IzinApiController::class, 'proses'])->whereIn('aksi', AlurIzin::AKSI)->whereNumber('izin')->name('izin.proses');

            Route::get('siswa/{siswa}', [SiswaApiController::class, 'show'])->whereNumber('siswa')->name('siswa.show');
            Route::get('pelanggaran/{pelanggaran}', [PelanggaranApiController::class, 'show'])->whereNumber('pelanggaran')->name('pelanggaran.show');
        });
    });
});
