<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Endpoint GET /api/tms/fleet-positions (App\Http\Middleware\TmsApiKey) —
    // isi dengan string acak panjang (mis. `php artisan tinker --execute="echo bin2hex(random_bytes(32));"`)
    // saat deploy. Kosong = endpoint menolak SEMUA request (fail-closed).
    'tms' => [
        'api_key' => env('TMS_API_KEY'),
        // Opsional — dipakai untuk rotasi key tanpa downtime, lihat
        // App\Http\Middleware\TmsApiKey.
        'previous_api_key' => env('TMS_API_KEY_PREVIOUS'),
        // Opsional — daftar IP server TMS dipisah koma, lapisan tambahan di
        // luar API key. Kosong = tidak ada pembatasan jaringan.
        'allowed_ips' => env('TMS_ALLOWED_IPS'),

        // Arah KEBALIKAN dari 3 key di atas (yang melindungi endpoint OSPOD
        // dari TMS): ini dipakai OSPOD untuk memanggil TMS
        // (App\Services\TmsFleetLegalDocClient, endpoint masa berlaku
        // dokumen legal kendaraan). base_url + ospod_consumer_api_key harus
        // cocok dengan config('services.ospod_consumer.*') di sisi TMS.
        'base_url' => env('TMS_API_BASE_URL'),
        'ospod_consumer_api_key' => env('TMS_OSPOD_CONSUMER_API_KEY'),
    ],

];
