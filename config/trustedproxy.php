<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted Reverse Proxies
    |--------------------------------------------------------------------------
    |
    | Read natively by Illuminate\Http\Middleware\TrustProxies so X-Forwarded-*
    | headers from Authentik / Nginx Proxy Manager (172.16.61.222) are trusted
    | safely and compatibly with `php artisan config:cache`.
    |
    */
    'proxies' => env('TRUSTED_PROXIES', '172.16.61.222'),
];
