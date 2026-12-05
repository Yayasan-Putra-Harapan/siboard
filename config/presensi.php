<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Akurasi GPS maksimal
    |--------------------------------------------------------------------------
    |
    | Presensi dengan coords.accuracy lebih besar dari nilai ini (meter) ditolak.
    | Kosong = tidak dibatasi; akurasi tetap disimpan untuk analisis (PLAN 4.3 cek 6).
    |
    */
    'akurasi_maks_meter' => is_numeric(env('PRESENSI_AKURASI_MAKS_METER'))
        ? (float) env('PRESENSI_AKURASI_MAKS_METER')
        : null,

    /*
    |--------------------------------------------------------------------------
    | Batas koreksi & izin susulan
    |--------------------------------------------------------------------------
    |
    | Musyrif mengoreksi kehadiran, dan siswa/musyrif mengajukan izin susulan,
    | paling lambat H+n setelah tanggalnya. Admin & pengelola tidak dibatasi.
    |
    */
    'batas_koreksi_hari' => (int) env('PRESENSI_BATAS_KOREKSI_HARI', 2),

    /*
    |--------------------------------------------------------------------------
    | Riwayat & rekap
    |--------------------------------------------------------------------------
    |
    | Rentang terjauh (bulan ke belakang) riwayat presensi, dan rentang
    | terpanjang (hari) satu kali rekap.
    |
    */
    'riwayat_maks_bulan' => (int) env('PRESENSI_RIWAYAT_MAKS_BULAN', 12),

    'rekap_maks_hari' => 31,

];
