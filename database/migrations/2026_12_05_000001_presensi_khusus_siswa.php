<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Presensi guru & karyawan dipindah ke aplikasi Presensi Pegawai (TA/PLAN-PRESENSI-PEGAWAI.md),
 * jadi SiBoard hanya menangani presensi siswa asrama:
 *
 *  - users.kategori selain 'siswa' dikosongkan (pegawai tidak lagi wajib presensi di SiBoard);
 *  - kategori guru/karyawan dibuang dari sesi_presensi dan hari_libur;
 *  - sesi yang tadinya khusus pegawai dinonaktifkan (riwayat presensinya tetap tersimpan);
 *  - hari libur yang tadinya khusus pegawai dihapus (tidak berpengaruh ke siswa).
 *
 * Tidak bisa dibalik: kategori pegawai yang sudah dikosongkan tidak diketahui lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNotNull('kategori')->where('kategori', '!=', 'siswa')->update(['kategori' => null]);

        foreach (DB::table('sesi_presensi')->select('id', 'kategori', 'keterangan')->lazyById() as $sesi) {
            $kategori = self::daftar($sesi->kategori);

            if ($kategori === ['siswa']) {
                continue;
            }

            if (in_array('siswa', $kategori, true)) {
                DB::table('sesi_presensi')->where('id', $sesi->id)->update(['kategori' => json_encode(['siswa'])]);

                continue;
            }

            $catatan = 'Dinonaktifkan: presensi guru & karyawan pindah ke aplikasi Presensi Pegawai.';
            DB::table('sesi_presensi')->where('id', $sesi->id)->update([
                'kategori' => json_encode(['siswa']),
                'is_active' => false,
                'keterangan' => trim(trim((string) $sesi->keterangan).' '.$catatan),
            ]);
        }

        foreach (DB::table('hari_libur')->select('id', 'kategori')->lazyById() as $libur) {
            $kategori = self::daftar($libur->kategori);

            if ($kategori === ['siswa']) {
                continue;
            }

            in_array('siswa', $kategori, true)
                ? DB::table('hari_libur')->where('id', $libur->id)->update(['kategori' => json_encode(['siswa'])])
                : DB::table('hari_libur')->where('id', $libur->id)->delete();
        }
    }

    public function down(): void
    {
        // Sengaja kosong: kategori pegawai yang dikosongkan tidak bisa dipulihkan.
    }

    /** @return list<string> */
    private static function daftar(mixed $json): array
    {
        $isi = is_string($json) ? json_decode($json, true) : $json;

        return is_array($isi) ? array_values(array_filter($isi, 'is_string')) : [];
    }
};
