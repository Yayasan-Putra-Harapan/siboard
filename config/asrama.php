<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Titik tengah peta
    |--------------------------------------------------------------------------
    |
    | Dipakai editor area gedung bila belum ada poligon sama sekali. Nilai bawaan
    | hanya CONTOH (sekitar Purwokerto); isi dengan koordinat lahan Yayasan Putra
    | Harapan yang sebenarnya lewat .env.
    |
    */
    'peta' => [
        'lat' => (float) env('ASRAMA_PETA_LAT', -7.4245),
        'lng' => (float) env('ASRAMA_PETA_LNG', 109.2302),
        'zoom' => (int) env('ASRAMA_PETA_ZOOM', 18),
    ],

    /*
    |--------------------------------------------------------------------------
    | Akun admin pertama
    |--------------------------------------------------------------------------
    |
    | Dibuat AdminSeeder (php artisan db:seed --class=AdminSeeder --force) bila
    | belum ada admin aktif. Akun Master Data tidak pernah berperan admin, jadi
    | server baru butuh satu akun lokal ini untuk memberi peran pengelola/admin.
    | Di produksi email & kata sandi wajib diisi; lokal/demo memakai
    | admin@siboard.test / password bila kosong.
    |
    */
    'admin_awal' => [
        'nama' => env('ADMIN_AWAL_NAMA', 'Admin Yayasan'),
        'email' => env('ADMIN_AWAL_EMAIL'),
        'password' => env('ADMIN_AWAL_PASSWORD'),
    ],

];
