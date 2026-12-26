<?php

namespace App\Services\Auth\Authentik;

use App\Exceptions\OidcAuthenticationException;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AuthentikOidcService
{
    /**
     * Sensitive claim keys that must never be stored in user metadata or session.
     *
     * @var list<string>
     */
    private const SENSITIVE_KEYS = [
        'password',
        'password_hash',
        'client_secret',
        'secret',
    ];

    /**
     * Build the Authentik OIDC Authorization Endpoint URL.
     */
    public function buildAuthorizationUrl(string $redirectUri, string $state): string
    {
        $authorizeUrl = (string) config('authentik_oidc.authorize_url');
        $separator = str_contains($authorizeUrl, '?') ? '&' : '?';

        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => (string) config('authentik_oidc.client_id'),
            'redirect_uri' => $redirectUri,
            'scope' => (string) config('authentik_oidc.scopes', 'openid profile email simrs:pegawai'),
            'state' => $state,
        ]);

        return $authorizeUrl . $separator . $query;
    }

    /**
     * Exchange authorization code for access_token / id_token / refresh_token (server-to-server).
     *
     * @throws OidcAuthenticationException
     */
    public function exchangeCodeForTokens(string $code, string $redirectUri): array
    {
        $endpoint = (string) config('authentik_oidc.token_url');
        $timeout = max(1, (int) config('authentik_oidc.timeout_seconds', 10));

        try {
            $response = Http::asForm()
                ->timeout($timeout)
                ->post($endpoint, [
                    'grant_type' => 'authorization_code',
                    'client_id' => (string) config('authentik_oidc.client_id'),
                    'client_secret' => (string) config('authentik_oidc.client_secret'),
                    'code' => $code,
                    'redirect_uri' => $redirectUri,
                ]);
        } catch (Throwable $e) {
            Log::error('Authentik OIDC token exchange connection error: ' . $e->getMessage(), [
                'endpoint' => $endpoint,
            ]);

            throw new OidcAuthenticationException(
                'Tidak dapat terhubung ke server SSO Authentik saat menukar kode otorisasi. Silakan coba lagi atau gunakan metode login alternatif.'
            );
        }

        if ($response->failed()) {
            Log::error('Authentik OIDC token exchange failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new OidcAuthenticationException('Gagal menukar token otorisasi ke server Authentik.');
        }

        $tokenData = $response->json();

        if (!is_array($tokenData) || empty($tokenData['access_token'])) {
            throw new OidcAuthenticationException('Respons token dari server Authentik tidak valid.');
        }

        return $tokenData;
    }

    /**
     * Fetch complete employee profile and `simrs:pegawai` claims from Authentik UserInfo endpoint.
     *
     * @throws OidcAuthenticationException
     */
    public function fetchUserInfo(string $accessToken): array
    {
        $endpoint = (string) config('authentik_oidc.userinfo_url');
        $timeout = max(1, (int) config('authentik_oidc.timeout_seconds', 10));

        try {
            $response = Http::withToken($accessToken)
                ->timeout($timeout)
                ->get($endpoint);
        } catch (Throwable $e) {
            Log::error('Authentik OIDC UserInfo connection error: ' . $e->getMessage(), [
                'endpoint' => $endpoint,
            ]);

            throw new OidcAuthenticationException(
                'Tidak dapat terhubung ke server SSO Authentik untuk mengambil profil pegawai.'
            );
        }

        if ($response->failed()) {
            Log::error('Authentik OIDC UserInfo fetch failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new OidcAuthenticationException('Gagal mengambil profil pengguna dari server Authentik.');
        }

        $data = $response->json();

        if (!is_array($data)) {
            throw new OidcAuthenticationException('Format profil pengguna dari server Authentik tidak valid.');
        }

        return $this->sanitizeClaims($data);
    }

    /**
     * Safely decode JWT payload without third-party dependencies.
     */
    public function parseJwtPayload(?string $jwt): array
    {
        if (!$jwt || !is_string($jwt)) {
            return [];
        }

        $parts = explode('.', $jwt);
        if (count($parts) < 2) {
            return [];
        }

        $payload = $parts[1];
        $remainder = strlen($payload) % 4;
        if ($remainder) {
            $payload .= str_repeat('=', 4 - $remainder);
        }

        $decodedJson = base64_decode(strtr($payload, '-_', '+/'));
        if (!$decodedJson) {
            return [];
        }

        $claims = json_decode($decodedJson, true);

        return is_array($claims) ? $this->sanitizeClaims($claims) : [];
    }

    /**
     * Strip sensitive credential keys defensively from any claim array.
     */
    public function sanitizeClaims(array $claims): array
    {
        $sanitized = [];

        foreach ($claims as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SENSITIVE_KEYS, true)) {
                continue;
            }

            $sanitized[$key] = is_array($value) ? $this->sanitizeClaims($value) : $value;
        }

        return $sanitized;
    }

    /**
     * Synchronize or JIT-provision the Authentik OIDC user into SIPAKAR while strictly
     * preserving SIPAKAR roles, units, sub-units, and delegated permissions.
     *
     * @throws OidcAuthenticationException
     */
    public function syncUser(array $tokenData, array $userInfo): User
    {
        $idTokenClaims = $this->parseJwtPayload($tokenData['id_token'] ?? null);
        $claims = $this->sanitizeClaims(array_merge($idTokenClaims, $userInfo));

        $sub = trim((string) ($claims['sub'] ?? ''));
        $username = trim((string) ($claims['username'] ?? $claims['preferred_username'] ?? ''));
        $nipClaim = trim((string) ($claims['nip'] ?? ''));
        $emailClaim = trim((string) ($claims['email'] ?? ''));

        $primaryIdentifier = $username !== '' ? $username : $nipClaim;

        if ($primaryIdentifier === '' && $sub === '') {
            throw new OidcAuthenticationException('Username tidak ditemukan pada respons SSO Authentik.');
        }

        $displayName = trim((string) (
            $claims['nama']
            ?? $claims['name']
            ?? ($primaryIdentifier !== '' ? "Pegawai {$primaryIdentifier}" : 'Pegawai RSUD')
        ));

        $fallbackLocalPart = preg_replace('/[^A-Za-z0-9._-]/', '', $primaryIdentifier !== '' ? $primaryIdentifier : $sub) ?: 'pegawai';
        $defaultEmail = strtolower($fallbackLocalPart) . '@rsudkardinah.tegal.go.id';

        // Hierarchical lookup compatible with legacy SIMRS OIDC users & new Authentik claims
        $user = null;
        if ($sub !== '') {
            $user = User::where('simrs_sub', $sub)->first();
        }
        if (!$user && $username !== '') {
            $user = User::whereRaw('LOWER(nip) = ?', [mb_strtolower($username)])->first();
        }
        if (!$user && $nipClaim !== '' && mb_strtolower($nipClaim) !== mb_strtolower($username)) {
            $user = User::whereRaw('LOWER(nip) = ?', [mb_strtolower($nipClaim)])->first();
        }
        if (!$user && $emailClaim !== '') {
            $user = User::whereRaw('LOWER(email) = ?', [mb_strtolower($emailClaim)])->first();
        }

        $metadata = array_merge(
            is_array($user?->simrs_metadata) ? $user->simrs_metadata : [],
            $claims,
            [
                'oidc_source' => 'authentik_oidc',
                'oidc_last_synced_at' => now()->toIso8601String(),
            ]
        );

        if ($user) {
            $updateData = [
                'name' => $displayName !== '' ? $displayName : $user->name,
                'nip' => $user->nip ?: ($primaryIdentifier !== '' ? $primaryIdentifier : $sub),
                'auth_provider' => 'simrs_oidc',
                'simrs_metadata' => $metadata,
            ];

            if ($emailClaim !== '' && !User::whereRaw('LOWER(email) = ?', [mb_strtolower($emailClaim)])->where('id', '!=', $user->id)->exists()) {
                $updateData['email'] = $emailClaim;
            }

            if ($sub !== '' && !User::where('simrs_sub', $sub)->where('id', '!=', $user->id)->exists()) {
                $updateData['simrs_sub'] = $sub;
            }

            $user->update($updateData);

            return $user;
        }

        if (!config('authentik_oidc.auto_provision', true)) {
            $label = $primaryIdentifier !== '' ? $primaryIdentifier : $sub;
            Log::warning('Authentik OIDC: user belum terdaftar di database SiPakar (auto_provision=false)', [
                'username' => $username,
                'nip' => $nipClaim,
                'sub' => $sub,
            ]);

            throw new OidcAuthenticationException("Akun {$label} belum terdaftar di SiPakar. Silakan hubungi Administrator.");
        }

        $resolvedEmail = $emailClaim !== '' ? $emailClaim : $defaultEmail;
        if (User::whereRaw('LOWER(email) = ?', [mb_strtolower($resolvedEmail)])->exists()) {
            $resolvedEmail = strtolower($fallbackLocalPart) . '.' . Str::lower(Str::random(4)) . '@rsudkardinah.tegal.go.id';
        }

        $resolvedSub = ($sub !== '' && !User::where('simrs_sub', $sub)->exists()) ? $sub : null;

        return User::create([
            'name' => $displayName,
            'email' => $resolvedEmail,
            'simrs_sub' => $resolvedSub,
            'nip' => $primaryIdentifier !== '' ? $primaryIdentifier : $sub,
            'password' => Hash::make(Str::random(32)),
            'role' => (string) config('authentik_oidc.default_role', 'Operator'),
            'auth_provider' => 'simrs_oidc',
            'simrs_metadata' => $metadata,
            'is_active' => true,
        ]);
    }

    /**
     * Verify whether an Authentik access token is still active at UserInfo endpoint.
     *
     * @return array{status: 'valid'|'unauthorized'|'unreachable', userinfo: ?array, http_status: ?int}
     */
    public function verifyAccessToken(string $accessToken): array
    {
        $endpoint = (string) config('authentik_oidc.userinfo_url');
        $timeout = max(1, (int) config('authentik_oidc.session_check_timeout', 3));

        try {
            $response = Http::withToken($accessToken)
                ->timeout($timeout)
                ->get($endpoint);

            if ($response->successful()) {
                $data = $response->json();

                return [
                    'status' => 'valid',
                    'userinfo' => is_array($data) ? $this->sanitizeClaims($data) : null,
                    'http_status' => $response->status(),
                ];
            }

            if (in_array($response->status(), [401, 403], true)) {
                Log::warning('Authentik OIDC access token rejected by UserInfo endpoint', [
                    'status' => $response->status(),
                ]);

                return [
                    'status' => 'unauthorized',
                    'userinfo' => null,
                    'http_status' => $response->status(),
                ];
            }

            Log::warning('Authentik OIDC UserInfo verification returned unexpected status', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return [
                'status' => 'unreachable',
                'userinfo' => null,
                'http_status' => $response->status(),
            ];
        } catch (Throwable $e) {
            Log::warning('Authentik OIDC UserInfo verification unreachable: ' . $e->getMessage(), [
                'endpoint' => $endpoint,
            ]);

            return [
                'status' => 'unreachable',
                'userinfo' => null,
                'http_status' => null,
            ];
        }
    }

    /**
     * Refresh an Authentik access token with explicit status classification.
     *
     * @return array{
     *     status: 'refreshed'|'expired'|'unreachable',
     *     token_data: ?array,
     *     http_status: ?int,
     *     refresh_token?: ?string,
     *     expires_in?: int,
     *     expires_at?: int,
     *     verified_at?: int
     * }
     */
    public function refreshTokenWithStatus(?string $refreshToken = null, ?int $timeoutSeconds = null): array
    {
        $refreshToken = $refreshToken ?: session('authentik_refresh_token');

        if (!$refreshToken) {
            return [
                'status' => 'expired',
                'token_data' => null,
                'http_status' => null,
            ];
        }

        $endpoint = (string) config('authentik_oidc.token_url');
        $timeout = $timeoutSeconds ?? max(1, (int) config('authentik_oidc.session_check_timeout', 3));

        try {
            $response = Http::asForm()
                ->timeout($timeout)
                ->post($endpoint, [
                    'grant_type' => 'refresh_token',
                    'client_id' => (string) config('authentik_oidc.client_id'),
                    'client_secret' => (string) config('authentik_oidc.client_secret'),
                    'refresh_token' => $refreshToken,
                ]);

            if ($response->successful()) {
                $tokenData = $response->json();

                if (is_array($tokenData) && !empty($tokenData['access_token'])) {
                    $expiresIn = (int) ($tokenData['expires_in'] ?? 900);
                    $expiresAt = now()->addSeconds($expiresIn)->timestamp;
                    $verifiedAt = now()->timestamp;
                    $newRefreshToken = $tokenData['refresh_token'] ?? $refreshToken;

                    session([
                        'authentik_access_token' => $tokenData['access_token'],
                        'authentik_refresh_token' => $newRefreshToken,
                        'authentik_token_expires_in' => $expiresIn,
                        'authentik_token_expires_at' => $expiresAt,
                        'authentik_last_verified_at' => $verifiedAt,
                    ]);

                    return [
                        'status' => 'refreshed',
                        'token_data' => $tokenData,
                        'refresh_token' => $newRefreshToken,
                        'expires_in' => $expiresIn,
                        'expires_at' => $expiresAt,
                        'verified_at' => $verifiedAt,
                        'http_status' => $response->status(),
                    ];
                }

                return [
                    'status' => 'unreachable',
                    'token_data' => null,
                    'http_status' => $response->status(),
                ];
            }

            if (in_array($response->status(), [400, 401, 403], true)) {
                Log::warning('Authentik OIDC refresh token rejected', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return [
                    'status' => 'expired',
                    'token_data' => null,
                    'http_status' => $response->status(),
                ];
            }

            return [
                'status' => 'unreachable',
                'token_data' => null,
                'http_status' => $response->status(),
            ];
        } catch (Throwable $e) {
            Log::warning('Authentik OIDC refresh token unreachable: ' . $e->getMessage(), [
                'endpoint' => $endpoint,
            ]);

            return [
                'status' => 'unreachable',
                'token_data' => null,
                'http_status' => null,
            ];
        }
    }

    /**
     * Safely rotate Authentik refresh token using a per-session cache lock to prevent
     * false logouts from concurrent requests during Token Rotation.
     */
    public function rotateSessionTokenSafely(string $sessionId, ?string $currentRefreshToken, int $currentExpiresAt): array
    {
        $rotatedCacheKey = "authentik_oidc_rotated:{$sessionId}";
        $lockKey = "authentik_oidc_refresh:{$sessionId}";

        $executeRotation = function () use ($rotatedCacheKey, $currentRefreshToken, $currentExpiresAt): array {
            $cached = Cache::get($rotatedCacheKey);

            if (is_array($cached) && !empty($cached['access_token'])) {
                $sameSourceToken = $currentRefreshToken !== null
                    && ($cached['previous_refresh_token'] ?? null) === $currentRefreshToken;
                $newerExpiry = (int) ($cached['expires_at'] ?? 0) > $currentExpiresAt;

                if ($sameSourceToken || $newerExpiry) {
                    session([
                        'authentik_access_token' => $cached['access_token'],
                        'authentik_refresh_token' => $cached['refresh_token'] ?? $currentRefreshToken,
                        'authentik_token_expires_in' => (int) ($cached['expires_in'] ?? 900),
                        'authentik_token_expires_at' => (int) ($cached['expires_at'] ?? now()->addSeconds(900)->timestamp),
                        'authentik_last_verified_at' => (int) ($cached['verified_at'] ?? now()->timestamp),
                    ]);

                    return [
                        'status' => 'refreshed',
                        'token_data' => $cached,
                        'from_cache' => true,
                        'http_status' => 200,
                    ];
                }
            }

            $result = $this->refreshTokenWithStatus($currentRefreshToken);

            if ($result['status'] === 'refreshed' && is_array($result['token_data'])) {
                Cache::put($rotatedCacheKey, [
                    'previous_refresh_token' => $currentRefreshToken,
                    'access_token' => $result['token_data']['access_token'],
                    'refresh_token' => $result['refresh_token'] ?? $currentRefreshToken,
                    'expires_in' => $result['expires_in'] ?? 900,
                    'expires_at' => $result['expires_at'] ?? now()->addSeconds(900)->timestamp,
                    'verified_at' => $result['verified_at'] ?? now()->timestamp,
                ], now()->addSeconds(30));
            }

            return $result;
        };

        try {
            $lock = Cache::lock($lockKey, 10);

            return $lock->block(5, $executeRotation);
        } catch (LockTimeoutException $e) {
            Log::warning('Authentik OIDC refresh lock timeout', [
                'session_id' => $sessionId,
                'message' => $e->getMessage(),
            ]);

            $cached = Cache::get($rotatedCacheKey);
            if (is_array($cached) && !empty($cached['access_token'])) {
                session([
                    'authentik_access_token' => $cached['access_token'],
                    'authentik_refresh_token' => $cached['refresh_token'] ?? $currentRefreshToken,
                    'authentik_token_expires_in' => (int) ($cached['expires_in'] ?? 900),
                    'authentik_token_expires_at' => (int) ($cached['expires_at'] ?? now()->addSeconds(900)->timestamp),
                    'authentik_last_verified_at' => (int) ($cached['verified_at'] ?? now()->timestamp),
                ]);

                return [
                    'status' => 'refreshed',
                    'token_data' => $cached,
                    'from_cache' => true,
                    'http_status' => 200,
                ];
            }

            return [
                'status' => 'unreachable',
                'token_data' => null,
                'http_status' => null,
            ];
        } catch (Throwable $e) {
            return $executeRotation();
        }
    }
}
