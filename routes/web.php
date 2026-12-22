<?php

use App\Http\Controllers\Web\AkunController;
use App\Http\Controllers\Web\GedungController;
use App\Http\Controllers\Web\IzinController;
use App\Http\Controllers\Web\KamarController;
use App\Http\Controllers\Web\OperasionalController;
use App\Http\Controllers\Web\PantauPresensiController;
use App\Http\Controllers\Web\PelanggaranController;
use App\Http\Controllers\Web\PenggunaController;
use App\Http\Controllers\Web\PresensiController;
use App\Http\Controllers\Web\SesiPresensiController;
use App\Http\Controllers\Web\SsoController;
use App\Services\Asrama\AlurIzin;
use App\Services\Asrama\LayananKunjungan;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Antarmuka web SiBoard (Laravel + Inertia + React, sesi login)
|--------------------------------------------------------------------------
| Halaman di resources/js/Pages. Logika sama dengan REST API (routes/api.php): app/Services.
| Pembagian peran sama dengan API; menu di sidebar mengikuti `auth.user.can`.
*/

Route::get('/', [AkunController::class, 'beranda'])->name('beranda');

Route::middleware('guest')->group(function () {
    Route::get('login', [AkunController::class, 'halamanLogin'])->name('login');
    Route::post('login', [AkunController::class, 'login'])->middleware('throttle:login')->name('login.store');

    // Login lewat portal SSO yayasan (config/sso.php). /auth/callback = redirect URI terdaftar di SSO.
    Route::get('auth/sso', [SsoController::class, 'masuk'])->name('sso.masuk');
    Route::get('auth/callback', [SsoController::class, 'callback'])->name('sso.callback');
});

Route::middleware(['auth', 'aktif'])->group(function () {
    Route::post('logout', [AkunController::class, 'logout'])->name('logout');

    Route::get('dasbor', [AkunController::class, 'dasbor'])->name('dasbor');

    /* ------------------------------------------------------------------ pengaturan akun sendiri */
    Route::redirect('pengaturan', 'pengaturan/profil');
    Route::get('pengaturan/profil', [AkunController::class, 'profil'])->name('profil.edit');
    Route::put('pengaturan/profil', [AkunController::class, 'simpanProfil'])->name('profil.update');
    Route::get('pengaturan/kata-sandi', [AkunController::class, 'kataSandi'])->name('kata-sandi.edit');
    Route::put('pengaturan/kata-sandi', [AkunController::class, 'simpanKataSandi'])->name('kata-sandi.update');
    Route::get('pengaturan/tampilan', [AkunController::class, 'tampilan'])->name('tampilan');

    /* ------------------------------------------------------------------ presensi mandiri (punya kategori presensi) */
    Route::middleware('can:presensi-mandiri')->group(function () {
        Route::get('presensi', [PresensiController::class, 'index'])->name('presensi.index');
        Route::post('presensi', [PresensiController::class, 'store'])->middleware('throttle:10,1')->name('presensi.store');
    });

    /* ------------------------------------------------------------------ admin */
    Route::middleware('role:admin')->group(function () {
        Route::get('master/pengguna', [PenggunaController::class, 'index'])->name('pengguna.index');
        Route::post('master/pengguna', [PenggunaController::class, 'store'])->name('pengguna.store');
        Route::put('master/pengguna/{pengguna}', [PenggunaController::class, 'update'])->name('pengguna.update');
        Route::delete('master/pengguna/{pengguna}', [PenggunaController::class, 'destroy'])->name('pengguna.destroy');
        Route::post('master/sinkronisasi', [PenggunaController::class, 'sinkronkan'])->middleware('throttle:6,1')->name('sinkronisasi.store');
    });

    /* ------------------------------------------------------------------ admin & pengelola */
    Route::middleware('role:admin,pengelola')->group(function () {
        Route::get('master/gedung', [GedungController::class, 'index'])->name('gedung.index');
        Route::post('master/gedung', [GedungController::class, 'store'])->name('gedung.store');
        Route::put('master/gedung/{gedung}', [GedungController::class, 'update'])->name('gedung.update');
        Route::delete('master/gedung/{gedung}', [GedungController::class, 'destroy'])->name('gedung.destroy');
        Route::get('master/gedung/{gedung}/area', [GedungController::class, 'area'])->name('gedung.area');
        Route::put('master/gedung/{gedung}/area', [GedungController::class, 'simpanArea'])->name('gedung.area.update');

        Route::post('asrama/kamar', [KamarController::class, 'store'])->name('kamar.store');
        Route::put('asrama/kamar/{kamar}', [KamarController::class, 'update'])->name('kamar.update');
        Route::delete('asrama/kamar/{kamar}', [KamarController::class, 'destroy'])->name('kamar.destroy');
        Route::post('asrama/kamar/{kamar}/penghuni', [KamarController::class, 'tempatkan'])->name('penghuni.store');
        Route::patch('asrama/penghuni/{penghuni}/pindah', [KamarController::class, 'pindah'])->name('penghuni.pindah');
        Route::patch('asrama/penghuni/{penghuni}/keluar', [KamarController::class, 'keluar'])->name('penghuni.keluar');

        Route::get('asrama/kategori-pelanggaran', [PelanggaranController::class, 'kategori'])->name('kategori-pelanggaran.index');
        Route::post('asrama/kategori-pelanggaran', [PelanggaranController::class, 'simpanKategori'])->name('kategori-pelanggaran.store');
        Route::put('asrama/kategori-pelanggaran/{kategori}', [PelanggaranController::class, 'perbaruiKategori'])->name('kategori-pelanggaran.update');
        Route::delete('asrama/kategori-pelanggaran/{kategori}', [PelanggaranController::class, 'hapusKategori'])->name('kategori-pelanggaran.destroy');
        Route::delete('asrama/pelanggaran/{pelanggaran}', [PelanggaranController::class, 'destroy'])->whereNumber('pelanggaran')->name('pelanggaran.destroy');

        Route::get('asrama/pengumuman', [OperasionalController::class, 'pengumuman'])->name('pengumuman.index');
        Route::post('asrama/pengumuman', [OperasionalController::class, 'simpanPengumuman'])->name('pengumuman.store');
        Route::put('asrama/pengumuman/{pengumuman}', [OperasionalController::class, 'perbaruiPengumuman'])->name('pengumuman.update');
        Route::delete('asrama/pengumuman/{pengumuman}', [OperasionalController::class, 'hapusPengumuman'])->name('pengumuman.destroy');

        // Sesi presensi: presensi hanya diterima saat sesi dibuka & dari area gedung sahnya.
        Route::get('presensi/sesi', [SesiPresensiController::class, 'index'])->name('presensi.sesi.index');
        Route::post('presensi/sesi', [SesiPresensiController::class, 'store'])->name('presensi.sesi.store');
        Route::put('presensi/sesi/{sesi}', [SesiPresensiController::class, 'update'])->name('presensi.sesi.update');
        Route::delete('presensi/sesi/{sesi}', [SesiPresensiController::class, 'destroy'])->name('presensi.sesi.destroy');

        Route::get('presensi/hari-libur', [PantauPresensiController::class, 'hariLibur'])->name('presensi.hari-libur.index');
        Route::post('presensi/hari-libur', [PantauPresensiController::class, 'simpanLibur'])->name('presensi.hari-libur.store');
        Route::put('presensi/hari-libur/{libur}', [PantauPresensiController::class, 'perbaruiLibur'])->name('presensi.hari-libur.update');
        Route::delete('presensi/hari-libur/{libur}', [PantauPresensiController::class, 'hapusLibur'])->name('presensi.hari-libur.destroy');
    });

    /* ------------------------------------------------------------------ petugas asrama (admin, pengelola, musyrif) */
    Route::middleware('role:admin,pengelola,musyrif')->group(function () {
        Route::get('asrama/kamar', [KamarController::class, 'index'])->name('kamar.index');

        Route::post('asrama/izin/dispensasi', [IzinController::class, 'dispensasi'])->name('izin.dispensasi');

        Route::get('presensi/pantau', [PantauPresensiController::class, 'pantau'])->name('presensi.pantau');
        Route::put('presensi/koreksi', [PantauPresensiController::class, 'koreksi'])->name('presensi.koreksi.store');
        Route::delete('presensi/koreksi/{koreksi}', [PantauPresensiController::class, 'hapusKoreksi'])->name('presensi.koreksi.destroy');
        Route::get('presensi/rekap', [PantauPresensiController::class, 'rekap'])->name('presensi.rekap');
        Route::get('presensi/rekap/ekspor', [PantauPresensiController::class, 'ekspor'])->name('presensi.rekap.ekspor');
        Route::get('asrama/kamar/{kamar}', [KamarController::class, 'show'])->name('kamar.show');

        Route::get('asrama/siswa', [OperasionalController::class, 'siswa'])->name('siswa.index');

        Route::get('asrama/pelanggaran', [PelanggaranController::class, 'index'])->name('pelanggaran.index');
        Route::post('asrama/pelanggaran', [PelanggaranController::class, 'store'])->name('pelanggaran.store');
        Route::post('asrama/pelanggaran/{pelanggaran}/pembinaan', [PelanggaranController::class, 'bina'])->name('pembinaan.store');

        Route::get('asrama/kunjungan', [OperasionalController::class, 'kunjungan'])->name('kunjungan.index');
        Route::post('asrama/kunjungan', [OperasionalController::class, 'jadwalkanKunjungan'])->name('kunjungan.store');
        Route::put('asrama/kunjungan/{kunjungan}', [OperasionalController::class, 'perbaruiKunjungan'])->name('kunjungan.update');
        Route::patch('asrama/kunjungan/{kunjungan}/{aksi}', [OperasionalController::class, 'prosesKunjungan'])
            ->whereIn('aksi', LayananKunjungan::AKSI)
            ->name('kunjungan.proses');

        Route::get('asrama/kesehatan', [OperasionalController::class, 'kesehatan'])->name('kesehatan.index');
        Route::post('asrama/kesehatan', [OperasionalController::class, 'catatKesehatan'])->name('kesehatan.store');
        Route::put('asrama/kesehatan/{catatan}', [OperasionalController::class, 'perbaruiKesehatan'])->name('kesehatan.update');
    });

    /* ------------------------------------------------------------------ petugas + siswa (siswa: miliknya sendiri) */
    Route::middleware('role:admin,pengelola,musyrif,siswa')->group(function () {
        Route::get('asrama/izin', [IzinController::class, 'index'])->name('izin.index');
        Route::post('asrama/izin', [IzinController::class, 'store'])->name('izin.store');
        Route::get('asrama/izin/{izin}/bukti', [IzinController::class, 'bukti'])->whereNumber('izin')->name('izin.bukti');
        Route::post('asrama/izin/{izin}', [IzinController::class, 'update'])->whereNumber('izin')->name('izin.update');
        Route::patch('asrama/izin/{izin}/{aksi}', [IzinController::class, 'proses'])->whereIn('aksi', AlurIzin::AKSI)->whereNumber('izin')->name('izin.proses');

        Route::get('asrama/siswa/{siswa}', [OperasionalController::class, 'profilSiswa'])->whereNumber('siswa')->name('siswa.show');
        Route::get('asrama/pelanggaran/{pelanggaran}', [PelanggaranController::class, 'show'])->whereNumber('pelanggaran')->name('pelanggaran.show');
    });
});
