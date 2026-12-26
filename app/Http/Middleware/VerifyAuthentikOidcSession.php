<?php

namespace App\Http\Middleware;

use App\Services\Auth\Authentik\AuthentikOidcService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class VerifyAuthentikOidcSession
{
    public function __construct(
        protected AuthentikOidcService $authentikService
    ) {}

    /**
     * Synchronize the local SIPAKAR session with the upstream Authentik OIDC session.
     * Completely isolated from the legacy SIMRS OIDC ROPC middleware.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::check()) {
            return $next($request);
        }

        if (!config('authentik_oidc.enabled', false) || !config('authentik_oidc.sync_session', true)) {
            return $next($request);
        }

        if (!$request->session()->get('authentik_oidc_authenticated', false)) {
            return $next($request);
        }

        if ($request->routeIs('logout', 'authentik.redirect', 'authentik.callback')) {
            return $next($request);
        }

        $accessToken = $request->session()->get('authentik_access_token');
        $refreshToken = $request->session()->get('authentik_refresh_token');
        $expiresAt = (int) $request->session()->get('authentik_token_expires_at', 0);
        $lastVerifiedAt = (int) $request->session()->get('authentik_last_verified_at', 0);

        $now = now()->timestamp;
        $leeway = max(0, (int) config('authentik_oidc.refresh_leeway_seconds', 60));
        $checkInterval = max(0, (int) config('authentik_oidc.session_check_interval', 300));
        $autoRefresh = (bool) config('authentik_oidc.auto_refresh_session', true);
        $failClosed = (bool) config('authentik_oidc.fail_closed_on_unreachable', false);

        if (empty($accessToken) && empty($refreshToken)) {
            return $this->expireSession($request, 'missing_tokens');
        }

        $isTokenExpired = $expiresAt > 0 && $now >= $expiresAt;
        $needsRefresh = empty($accessToken) || ($expiresAt > 0 && $now >= ($expiresAt - $leeway));

        // 1. Access token sudah/hampir habis -> coba refresh via Token Rotation terproteksi Cache::lock
        if ($needsRefresh) {
            if ($autoRefresh && !empty($refreshToken)) {
                $rotation = $this->authentikService->rotateSessionTokenSafely(
                    $request->session()->getId(),
                    (string) $refreshToken,
                    $expiresAt
                );

                if ($rotation['status'] === 'refreshed') {
                    return $next($request);
                }

                if ($rotation['status'] === 'expired') {
                    return $this->expireSession($request, 'refresh_rejected');
                }

                if ($failClosed || empty($accessToken) || $isTokenExpired) {
                    return $this->expireSession($request, 'refresh_unreachable_after_expiry');
                }

                Log::warning('Authentik OIDC pre-expiry refresh unreachable; allowing request until token expiry', [
                    'user_id' => Auth::id(),
                    'expires_at' => $expiresAt,
                ]);

                return $next($request);
            }

            if (empty($accessToken) || $isTokenExpired) {
                return $this->expireSession($request, 'access_token_expired');
            }
        }

        // 2. Cek berkala ke UserInfo Authentik untuk deteksi revocation dini
        if ($checkInterval > 0 && ($now - $lastVerifiedAt) >= $checkInterval) {
            $verification = $this->authentikService->verifyAccessToken((string) $accessToken);

            if ($verification['status'] === 'valid') {
                $request->session()->put('authentik_last_verified_at', $now);

                return $next($request);
            }

            if ($verification['status'] === 'unauthorized') {
                if ($autoRefresh && !empty($refreshToken)) {
                    $rotation = $this->authentikService->rotateSessionTokenSafely(
                        $request->session()->getId(),
                        (string) $refreshToken,
                        $expiresAt
                    );

                    if ($rotation['status'] === 'refreshed') {
                        return $next($request);
                    }
                }

                return $this->expireSession($request, 'userinfo_unauthorized');
            }

            if ($failClosed) {
                return $this->expireSession($request, 'userinfo_unreachable_fail_closed');
            }

            // Opsi 1: toleran gangguan jaringan sementara selama access_token belum habis (backoff 30 detik)
            $backoffTimestamp = max($lastVerifiedAt, $now - $checkInterval + 30);
            $request->session()->put('authentik_last_verified_at', $backoffTimestamp);

            Log::warning('Authentik OIDC periodic UserInfo check unreachable; tolerating until next retry window', [
                'user_id' => Auth::id(),
                'http_status' => $verification['http_status'],
            ]);
        }

        return $next($request);
    }

    /**
     * Invalidate local session and respond cleanly depending on Web (GET vs POST) or JSON/AJAX request.
     */
    protected function expireSession(Request $request, string $reason): Response
    {
        $userId = Auth::id();
        $isMutating = !$request->isMethodSafe();

        Log::info('Authentik OIDC session expired; logging out local SIPAKAR session', [
            'user_id' => $userId,
            'reason' => $reason,
            'method' => $request->method(),
            'path' => $request->path(),
        ]);

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $mutatingMessage = 'Sesi SSO Authentik Anda telah berakhir saat mengirim data. Perubahan yang baru saja Anda kirim TIDAK TERSIMPAN. Silakan login kembali dan kirim ulang data Anda.';
        $navigationMessage = 'Sesi SSO Authentik Anda telah berakhir. Silakan masuk kembali untuk melanjutkan.';

        if ($request->expectsJson() || $request->ajax() || $request->routeIs('authentik.session-status')) {
            return response()->json([
                'authenticated' => false,
                'code' => 'AUTHENTIK_SESSION_EXPIRED',
                'reason' => $reason,
                'message' => $isMutating
                    ? $mutatingMessage
                    : 'Sesi SSO Authentik Anda telah berakhir sehingga data yang belum terkirim belum tersimpan. Silakan perbarui sesi Anda.',
                'csrf_token' => csrf_token(),
                'login_url' => route('login'),
                'popup_url' => route('authentik.redirect', ['popup' => 1, 'expected_user_id' => $userId]),
            ], 401);
        }

        return redirect()
            ->route('login')
            ->with('error', $isMutating ? $mutatingMessage : $navigationMessage);
    }
}
