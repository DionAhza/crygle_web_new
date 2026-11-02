<?php

return [

    /*
    | Koneksi siaran bawaan. "log" (default) hanya menulis ke log sehingga chat tetap berjalan lewat polling.
    | Untuk real-time: pasang Laravel Reverb (composer require laravel/reverb), isi REVERB_* di .env,
    | set BROADCAST_CONNECTION=reverb, lalu jalankan `php artisan reverb:start`.
    */
    'default' => env('BROADCAST_CONNECTION', 'log'),

    'connections' => [

        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => env('REVERB_HOST'),
                'port' => env('REVERB_PORT', 443),
                'scheme' => env('REVERB_SCHEME', 'https'),
                'useTLS' => env('REVERB_SCHEME', 'https') === 'https',
            ],
            'client_options' => [
                // Opsi Guzzle tambahan bila diperlukan.
            ],
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
