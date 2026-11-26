<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Global External Notifications Switch
    |--------------------------------------------------------------------------
    |
    | Master toggle untuk seluruh pengiriman notifikasi eksternal.
    | Secara default bernilai false sampai konfigurasi gateway siap aktif.
    |
    */
    'enabled' => (bool) env('EXTERNAL_NOTIFICATIONS_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Dry-Run / Simulation Mode
    |--------------------------------------------------------------------------
    |
    | Bila bernilai true, sistem tidak menembak endpoint HTTP eksternal,
    | namun tetap mencatat log payload dan simulasi pengiriman untuk audit/test.
    |
    */
    'dry_run' => (bool) env('EXTERNAL_NOTIFICATIONS_DRY_RUN', false),

    /*
    |--------------------------------------------------------------------------
    | Dispatch Mode ('after_response' | 'queue' | 'sync')
    |--------------------------------------------------------------------------
    |
    | Default: 'after_response' agar notifikasi dikirim setelah respons HTTP
    | dikembalikan ke pengguna tanpa mewajibkan worker queue:work berjalan.
    |
    */
    'dispatch_mode' => env('NOTIFICATION_DISPATCH_MODE', 'after_response'),

    /*
    |--------------------------------------------------------------------------
    | User Self-Service Preferences Policy
    |--------------------------------------------------------------------------
    |
    | Menentukan apakah masing-masing pengguna diizinkan mengelola sendiri
    | daftar tujuan penerima dan langganan event melalui menu /profile.
    |
    */
    'allow_user_self_service' => (bool) env('NOTIFICATION_ALLOW_USER_SELF_SERVICE', true),

    /*
    |--------------------------------------------------------------------------
    | Supported External Channels & Gateways
    |--------------------------------------------------------------------------
    */
    'channels' => [
        'whatsapp' => [
            'driver' => 'temanerat',
            'label' => 'WhatsApp (TemanErat Gateway)',
            'enabled' => (bool) env('WA_GATEWAY_ENABLED', false),
            'base_url' => env('WA_GATEWAY_BASE_URL', 'http://172.16.61.112'),
            'send_path' => env('WA_GATEWAY_SEND_PATH', '/api/v1/send'),
            'api_key' => env('WA_GATEWAY_API_KEY', ''),
            'timeout_seconds' => (int) env('WA_GATEWAY_TIMEOUT', 5),
        ],
    ],
];
