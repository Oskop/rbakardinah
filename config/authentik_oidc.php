<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Authentik OIDC Authorization Code Flow Master Toggle
    |--------------------------------------------------------------------------
    |
    | Master toggle for the decoupled Authentik OIDC module. Can run alongside
    | or replace the legacy SIMRS OIDC ROPC module (config/simrs_oidc.php)
    | purely via .env without modifying application code.
    |
    */
    'enabled' => (bool) env('AUTHENTIK_OIDC_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Authentik OIDC Provider Endpoints & Credentials
    |--------------------------------------------------------------------------
    */
    'client_id' => env('AUTHENTIK_OIDC_CLIENT_ID', 'sipakar-oidc'),
    'client_secret' => env('AUTHENTIK_OIDC_CLIENT_SECRET'),
    'authorize_url' => env('AUTHENTIK_OIDC_AUTHORIZE_URL', 'https://auth.rsudkardinah.my.id/application/o/authorize/'),
    'token_url' => env('AUTHENTIK_OIDC_TOKEN_URL', 'https://auth.rsudkardinah.my.id/application/o/token/'),
    'userinfo_url' => env('AUTHENTIK_OIDC_USERINFO_URL', 'https://auth.rsudkardinah.my.id/application/o/userinfo/'),
    'end_session_url' => env('AUTHENTIK_OIDC_END_SESSION_URL', 'https://auth.rsudkardinah.my.id/application/o/sipakar-oidc/end-session/'),
    'scopes' => env('AUTHENTIK_OIDC_SCOPES', 'openid profile email simrs:pegawai'),

    /*
    |--------------------------------------------------------------------------
    | HTTP Timeout & User Provisioning Policy
    |--------------------------------------------------------------------------
    */
    'timeout_seconds' => (int) env('AUTHENTIK_OIDC_TIMEOUT', 10),
    'default_role' => env('AUTHENTIK_OIDC_DEFAULT_ROLE', 'Operator'),
    'auto_provision' => (bool) env('AUTHENTIK_OIDC_AUTO_PROVISION', true),

    /*
    |--------------------------------------------------------------------------
    | Session Synchronization & Anti-Hilang Data Policies (Opsi 1)
    |--------------------------------------------------------------------------
    */
    'sync_session' => (bool) env('AUTHENTIK_OIDC_SYNC_SESSION', true),
    'auto_refresh_session' => (bool) env('AUTHENTIK_OIDC_AUTO_REFRESH_SESSION', true),
    'session_check_interval' => (int) env('AUTHENTIK_OIDC_SESSION_CHECK_INTERVAL', 300),
    'session_check_timeout' => (int) env('AUTHENTIK_OIDC_SESSION_CHECK_TIMEOUT', 3),
    'refresh_leeway_seconds' => (int) env('AUTHENTIK_OIDC_REFRESH_LEEWAY', 60),
    'fail_closed_on_unreachable' => (bool) env('AUTHENTIK_OIDC_FAIL_CLOSED', false),

    /*
    |--------------------------------------------------------------------------
    | Single Logout (SLO) Redirect to Authentik End-Session Endpoint
    |--------------------------------------------------------------------------
    */
    'slo_enabled' => (bool) env('AUTHENTIK_OIDC_SLO_ENABLED', false),
];
