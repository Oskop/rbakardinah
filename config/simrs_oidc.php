<?php

return [
    /*
    |--------------------------------------------------------------------------
    | SIMRS OIDC SSO Enabled
    |--------------------------------------------------------------------------
    |
    | Master feature toggle to enable or disable SIMRS OIDC SSO login.
    | When disabled, the login page displays the standard local authentication.
    |
    */
    'enabled' => env('SIMRS_OIDC_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | SIMRS OIDC Server Endpoints & Credentials
    |--------------------------------------------------------------------------
    |
    | Configuration for connecting to RSUD Kardinah's SIMRS OAuth2 / OIDC Server.
    |
    */
    'base_url' => env('SIMRS_OIDC_BASE_URL', 'http://172.16.61.111:8080'),
    'token_endpoint' => env('SIMRS_OIDC_TOKEN_ENDPOINT', 'http://172.16.61.111:8080/oauth/v2/token'),
    'userinfo_endpoint' => env('SIMRS_OIDC_USERINFO_ENDPOINT', 'http://172.16.61.111:8080/oauth/v2/userinfo'),
    'logout_endpoint' => env('SIMRS_OIDC_LOGOUT_ENDPOINT', 'http://172.16.61.111:8080/oauth/v2/logout'),
    'client_id' => env('SIMRS_OIDC_CLIENT_ID', 'sipakar-client'),
    'client_secret' => env('SIMRS_OIDC_CLIENT_SECRET', 'sipakar-secret-key'),
    'scope' => env('SIMRS_OIDC_SCOPE', 'openid profile email simrs:pegawai'),
    
    /*
    |--------------------------------------------------------------------------
    | Request Timeout (seconds)
    |--------------------------------------------------------------------------
    |
    | Maximum time to wait for response from SIMRS server before gracefully
    | aborting with a user-friendly error message.
    |
    */
    'timeout_seconds' => (int) env('SIMRS_OIDC_TIMEOUT', 10),

    /*
    |--------------------------------------------------------------------------
    | Default Role for First-Time SSO Users
    |--------------------------------------------------------------------------
    |
    | The default role assigned to new employees logging in via SIMRS SSO for
    | the first time in SIPAKAR. Existing user roles are always preserved.
    |
    */
    'default_role' => env('SIMRS_OIDC_DEFAULT_ROLE', 'Operator'),

    /*
    |--------------------------------------------------------------------------
    | OIDC Session Synchronization & Expiry Policies
    |--------------------------------------------------------------------------
    |
    | Controls whether SIPAKAR sessions authenticated via SIMRS OIDC track the
    | upstream OIDC server session expiration, perform automatic token rotation,
    | and periodically verify active tokens against the UserInfo endpoint.
    |
    */
    'sync_session' => (bool) env('SIMRS_OIDC_SYNC_SESSION', true),
    'auto_refresh_session' => (bool) env('SIMRS_OIDC_AUTO_REFRESH_SESSION', true),
    'session_check_interval' => (int) env('SIMRS_OIDC_SESSION_CHECK_INTERVAL', 300),
    'session_check_timeout' => (int) env('SIMRS_OIDC_SESSION_CHECK_TIMEOUT', 3),
    'refresh_leeway_seconds' => (int) env('SIMRS_OIDC_REFRESH_LEEWAY', 60),
    'fail_closed_on_unreachable' => (bool) env('SIMRS_OIDC_FAIL_CLOSED', false),
];
