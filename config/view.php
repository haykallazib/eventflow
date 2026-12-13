<?php

return [

    /*
    |--------------------------------------------------------------------------
    | View Storage Paths
    |--------------------------------------------------------------------------
    |
    | Lokasi template Blade. Default sudah menunjuk ke resources/views.
    |
    */

    'paths' => [
        resource_path('views'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Compiled View Path
    |--------------------------------------------------------------------------
    |
    | Di serverless (Vercel) folder proyek read-only, jadi path ini WAJIB
    | berada di /tmp (lihat bootstrap/app.php -> VIEW_COMPILED_PATH).
    | Sengaja tidak memakai realpath() agar tidak menghasilkan false bila
    | folder belum ada saat config dimuat.
    |
    */

    'compiled' => env(
        'VIEW_COMPILED_PATH',
        storage_path('framework/views')
    ),

];
