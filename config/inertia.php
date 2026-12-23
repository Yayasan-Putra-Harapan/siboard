<?php

/*
|--------------------------------------------------------------------------
| Inertia
|--------------------------------------------------------------------------
|
| Hanya bagian `pages` yang ditimpa; sisanya memakai bawaan paket.
| Halaman ada di resources/js/Pages (P besar, lihat resources/js/app.tsx),
| sedangkan bawaan paket resources/js/pages. Di Windows keduanya sama, di
| Linux (CI, server) tidak: assertInertia lalu gagal "page component file
| does not exist".
|
*/

return [

    'pages' => [
        'ensure_pages_exist' => false,
        'paths' => [resource_path('js/Pages')],
        'extensions' => ['tsx', 'ts'],
    ],

];
