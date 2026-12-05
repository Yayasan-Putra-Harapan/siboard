<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Token aplikasi lain (sistem ke sistem)
    |--------------------------------------------------------------------------
    |
    | Aplikasi yayasan lain memanggil endpoint /api/v1/integrasi/* SiBoard dengan
    | header "Authorization: Bearer <token>". Token dibuat admin SiBoard
    | (mis. `php -r "echo bin2hex(random_bytes(32));"`) lalu diberikan ke tim
    | aplikasi itu. Kosong = integrasi dimatikan (503). Pisahkan dengan koma untuk
    | masa transisi ganti token (token lama & baru sama-sama berlaku sementara).
    |
    */
    'parent_app' => [
        'token' => array_values(array_filter(array_map('trim', explode(',', (string) env('PARENT_APP_TOKEN', ''))))),
    ],

];
