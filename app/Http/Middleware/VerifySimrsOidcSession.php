<?php

namespace App\Http\Middleware;

use App\Services\Auth\Oidc\SimrsOidcService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class VerifySimrsOidcSession
{
    public function __construct(
        protected SimrsOidcService $oidcService
    ) {}

    /**
     * Synchronize the local SIPAKAR session with the upstream SIMRS OIDC session.
     * Only applies to sessions that authenticated through SIMRS OIDC.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::check()) {
            return $next($request);
        }

        if (!config('simrs_oidc.enabled', true) || !config('simrs_oidc.sync_session', true)) {
            return $next($request);
        }

        if (!$request->session()->get('simrs_oidc_authenticated', false)) {
            return $next($request);
        }

        if ($request->routeIs('logout', 'auth.oidc.reauthenticate')) {
            return $next($request);
        }

        $accessToken = $request->session()->get('simrs_access_token');
        $refreshToken = $request->session()->get('simrs_refresh_token');
        $expiresAt = (int) $request->session()->get('simrs_token_expires_at', 0);
        $lastVerifiedAt = (int) $request->session()->get('simrs_last_verified_at', 0);

        $now = now()->timestamp;
        $leeway = max(0, (int) config('simrs_oidc.refresh_leeway_seconds', 60));
        $checkInterval = max(0, (int) config('simrs_oidc.session_check_interval', 300));
        $autoRefresh = (bool) config('simrs_oidc.auto_refresh_session', true);
        $failClosed = (bool) config('simrs_oidc.fail_closed_on_unreachable', false);

        if (empty($accessToken) && empty($refreshToken)) {
            return $this->expireSession($request, 'missing_tokens');
        }

        $isTokenExpired = $expiresAt > 0 && $now >= $expiresAt;
        $needsRefresh = empty($accessToken) || ($expiresAt > 0 && $now >= ($expiresAt - $leeway));

        // 1. Access token sudah/hampir habis -> coba refresh via Token Rotation terproteksi Cache::lock
        if ($needsRefresh) {
            if ($autoRefresh && !empty($refreshToken)) {
                $rotation = $this->oidcService->rotateSessionTokenSafely(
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

                // status === 'unreachable'
                if ($failClosed || empty($accessToken) || $isTokenExpired) {
                    return $this->expireSession($request, 'refresh_unreachable_after_expiry');
                }

                // Access token masih berada di jendela leeway sebelum expired (Opsi 1: toleran gangguan singkat)
                Log::warning('SIMRS OIDC pre-expiry refresh unreachable; allowing request until token expiry', [
                    'user_id' => Auth::id(),
                    'expires_at' => $expiresAt,
                ]);

                return $next($request);
            }

            if (empty($accessToken) || $isTokenExpired) {
                return $this->expireSession($request, 'access_token_expired');
            }
        }

        // 2. Access token belum mendekati habis -> cek berkala ke UserInfo endpoint untuk deteksi revocation dini
        if ($checkInterval > 0 && ($now - $lastVerifiedAt) >= $checkInterval) {
            $verification = $this->oidcService->verifyAccessToken((string) $accessToken);

            if ($verification['status'] === 'valid') {
                $request->session()->put('simrs_last_verified_at', $now);

                return $next($request);
            }

            if ($verification['status'] === 'unauthorized') {
                // Token ditolak UserInfo (mis. dicabut atau expired lebih cepat di server) -> coba refresh sekali jika diizinkan
                if ($autoRefresh && !empty($refreshToken)) {
                    $rotation = $this->oidcService->rotateSessionTokenSafely(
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

            // status === 'unreachable'
            if ($failClosed) {
                return $this->expireSession($request, 'userinfo_unreachable_fail_closed');
            }

            // Opsi 1: toleran gangguan singkat selama access_token belum habis; tunda retry 30 detik agar tidak memperlambat setiap klik
            $backoffTimestamp = max($lastVerifiedAt, $now - $checkInterval + 30);
            $request->session()->put('simrs_last_verified_at', $backoffTimestamp);

            Log::warning('SIMRS OIDC periodic UserInfo check unreachable; tolerating until next retry window', [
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

        Log::info('SIMRS OIDC session expired; logging out local SIPAKAR session', [
            'user_id' => $userId,
            'reason' => $reason,
            'method' => $request->method(),
            'path' => $request->path(),
        ]);

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $mutatingMessage = 'Sesi SSO SIMRS Anda telah berakhir saat mengirim data. Perubahan yang baru saja Anda kirim TIDAK TERSIMPAN. Silakan login kembali dan kirim ulang data Anda.';
        $navigationMessage = 'Sesi SSO SIMRS Anda telah berakhir. Silakan masuk kembali untuk melanjutkan.';

        if ($request->expectsJson() || $request->ajax() || $request->routeIs('auth.oidc.session-status')) {
            return response()->json([
                'authenticated' => false,
                'code' => 'OIDC_SESSION_EXPIRED',
                'reason' => $reason,
                'message' => $isMutating
                    ? $mutatingMessage
                    : 'Sesi SSO SIMRS Anda telah berakhir sehingga data yang belum terkirim belum tersimpan. Silakan login ulang untuk melanjutkan.',
                'csrf_token' => csrf_token(),
                'login_url' => route('login'),
            ], 401);
        }

        return redirect()
            ->route('login')
            ->with('error', $isMutating ? $mutatingMessage : $navigationMessage);
    }
}
