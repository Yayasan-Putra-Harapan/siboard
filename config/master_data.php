<?php

/*
|--------------------------------------------------------------------------
| Integrasi Master Data (MDM) Yayasan Putra Harapan
|--------------------------------------------------------------------------
|
| Data induk (siswa, karyawan/guru, unit, bangunan) dimiliki Master Data. SiBoard hanya menyimpan
| SALINAN BACA-SAJA (tabel cermin) yang diperbarui lewat sinkronisasi, dan login akun dari Master
| Data diteruskan ke endpoint /auth/login milik Master Data.
|
| Nama variabel MDM_API_BASE_URL & MDM_API_TOKEN mengikuti standar komunikasi antar-sistem di
| DEPLOYMENT.md Master Data (bagian 11).
|
*/

// "BOARDING, SMA" -> ['BOARDING', 'SMA']; kosong/bukan teks -> [] (semua unit).
$daftar = fn (mixed $nilai): array => array_values(array_filter(
    array_map(fn (string $s) => strtoupper(trim($s)), explode(',', is_string($nilai) ? $nilai : '')),
    fn (string $s) => $s !== '',
));

return [

    /*
    | http = server Master Data sungguhan.
    | fake = file JSON di `fixtures` (development/demo tanpa server Master Data). Ditolak di produksi.
    */
    'driver' => env('MDM_DRIVER', 'http'),

    // Produksi (jaringan Docker internal): http://app_master_data/api/v1
    'url' => rtrim((string) env('MDM_API_BASE_URL', 'http://localhost:8001/api/v1'), '/'),

    // Token Sanctum khusus SiBoard, diterbitkan admin Master Data di /api-tokens. Hanya untuk menarik data.
    'token' => env('MDM_API_TOKEN'),

    // Alamat web Master Data untuk tautan "ubah di Master Data" di antarmuka.
    'web_url' => env('MDM_WEB_URL', 'https://mdm.putraharapan.my.id'),

    'timeout' => (int) env('MDM_TIMEOUT', 10),

    // Ukuran halaman saat menarik daftar (master tidak membatasi per_page).
    'per_halaman' => (int) env('MDM_PER_HALAMAN', 100),

    // Nama perangkat yang dikirim ke /auth/login master (tercatat di activity log Master Data).
    'nama_perangkat' => env('MDM_NAMA_PERANGKAT', 'siboard'),

    /*
    | Cakupan sinkronisasi, berdasarkan kode_unit di Master Data (pisahkan dengan koma).
    | Kosong = semua unit.
    |   siswa    : hanya siswa unit Boarding yang menjadi penghuni asrama.
    |   karyawan : hanya pegawai unit Boarding (musyrif, pengelola, staf asrama). Presensi guru &
    |              karyawan semua unit ada di aplikasi Presensi Pegawai, bukan SiBoard.
    |   gedung   : bangunan semua unit (area presensi).
    */
    'cakupan' => [
        'unit_siswa' => $daftar(env('MDM_UNIT_SISWA', 'BOARDING')),
        'unit_karyawan' => $daftar(env('MDM_UNIT_KARYAWAN', 'BOARDING')),
        'unit_gedung' => $daftar(env('MDM_UNIT_GEDUNG', '')),
    ],

    // Jenjang unit yang bangunannya dianggap asrama saat pertama kali ditarik (masih bisa diubah).
    'jenjang_asrama' => ['BOARDING'],

    // Jadwal sinkronisasi otomatis (format cron). Butuh `php artisan schedule:work` atau cron schedule:run.
    'jadwal' => env('MDM_JADWAL_SINKRON', '0 1 * * *'),

    'fixtures' => database_path('fixtures/master-data'),

    // Kata sandi semua akun di fixture (hanya untuk driver fake).
    'fake_password' => env('MDM_FAKE_PASSWORD', 'password'),

];
