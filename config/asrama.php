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

];
