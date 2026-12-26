<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\OidcAuthenticationException;
use App\Http\Controllers\Controller;
use App\Services\Auth\Authentik\AuthentikOidcService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthentikSsoController extends Controller
{
    public function __construct(
        protected AuthentikOidcService $authentikService
    ) {}

    /**
     * Step 1 of OIDC Authorization Code Flow: generate state and redirect to Authentik.
     */
    public function redirect(Request $request): RedirectResponse|View
    {
        $isPopup = $request->boolean('popup');

        if (!config('authentik_oidc.enabled', false)) {
            $msg = 'Layanan SSO Authentik sedang dinonaktifkan. Silakan gunakan metode login yang tersedia.';

            if ($isPopup) {
                return $this->popupCallbackView([
                    'type' => 'AUTHENTIK_REAUTH_RESULT',
                    'authenticated' => false,
                    'message' => $msg,
                    'csrf_token' => csrf_token(),
                ]);
            }

            return redirect()->route('login')->with('error', $msg);
        }

        $state = Str::random(40);
        $request->session()->put('authentik_oauth_state', $state);

        if ($isPopup) {
            $expectedUserId = $request->filled('expected_user_id')
                ? (int) $request->input('expected_user_id')
                : Auth::id();

            $request->session()->put('authentik_oauth_popup', true);
            $request->session()->put('authentik_oauth_expected_user_id', $expectedUserId);
        } else {
            $request->session()->forget(['authentik_oauth_popup', 'authentik_oauth_expected_user_id']);
        }

        // Otomatis mengikuti domain publik (https://sipakar...) atau lokal LAN (http://172.16.61.249:8099)
        $redirectUri = url('/auth/authentik/callback');

        return redirect()->away(
            $this->authentikService->buildAuthorizationUrl($redirectUri, $state)
        );
    }

    /**
     * Step 2 of OIDC Authorization Code Flow: validate state, exchange code, fetch UserInfo,
     * synchronize user, and create local session.
     */
    public function callback(Request $request): RedirectResponse|View
    {
        $isPopup = (bool) $request->session()->pull('authentik_oauth_popup', false);
        $expectedUserId = $request->session()->pull('authentik_oauth_expected_user_id');

        if (!config('authentik_oidc.enabled', false)) {
            return $this->failureResponse(
                'Layanan SSO Authentik sedang dinonaktifkan.',
                $isPopup
            );
        }

        if ($request->filled('error')) {
            $errorDesc = trim((string) $request->query('error_description', $request->query('error')));
            Log::warning('Authentik OIDC callback returned OAuth error', [
                'error' => $request->query('error'),
                'error_description' => $errorDesc,
            ]);

            return $this->failureResponse(
                "Otorisasi SSO Authentik dibatalkan atau ditolak ({$errorDesc}).",
                $isPopup
            );
        }

        $expectedState = (string) $request->session()->pull('authentik_oauth_state', '');
        $givenState = (string) $request->query('state', '');

        if ($expectedState === '' || !hash_equals($expectedState, $givenState)) {
            Log::warning('Authentik OIDC callback state mismatch');

            return $this->failureResponse(
                'Sesi SSO Authentik tidak valid (state mismatch). Silakan coba masuk kembali.',
                $isPopup
            );
        }

        $code = trim((string) $request->query('code', ''));
        if ($code === '') {
            return $this->failureResponse(
                'Kode otorisasi tidak diterima dari server Authentik.',
                $isPopup
            );
        }

        $redirectUri = url('/auth/authentik/callback');

        try {
            $tokenData = $this->authentikService->exchangeCodeForTokens($code, $redirectUri);
            $userInfo = $this->authentikService->fetchUserInfo((string) $tokenData['access_token']);
            $user = $this->authentikService->syncUser($tokenData, $userInfo);

            if (!$user->is_active) {
                return $this->failureResponse(
                    'Akun Anda dinonaktifkan di SIPAKAR. Silakan hubungi Administrator.',
                    $isPopup
                );
            }

            $expiresIn = (int) ($tokenData['expires_in'] ?? 900);
            $nowTimestamp = now()->timestamp;

            Auth::login($user, false);
            $request->session()->regenerate();

            // Pastikan tidak ada marker sesi OIDC lama yang bentrok
            $request->session()->forget([
                'simrs_oidc_authenticated',
                'simrs_login_username',
                'simrs_access_token',
                'simrs_refresh_token',
                'simrs_token_expires_in',
                'simrs_token_expires_at',
                'simrs_last_verified_at',
            ]);

            $request->session()->put([
                'authentik_oidc_authenticated' => true,
                'authentik_access_token' => $tokenData['access_token'],
                'authentik_refresh_token' => $tokenData['refresh_token'] ?? null,
                'authentik_token_expires_in' => $expiresIn,
                'authentik_token_expires_at' => $nowTimestamp + $expiresIn,
                'authentik_last_verified_at' => $nowTimestamp,
                'authentik_claims' => $userInfo,
            ]);

            $dashboardUrl = $this->dashboardUrlForRole($user->role);

            if ($isPopup) {
                $sameUser = ($expectedUserId === null) || ((int) $expectedUserId === (int) $user->id);

                return $this->popupCallbackView([
                    'type' => 'AUTHENTIK_REAUTH_RESULT',
                    'authenticated' => true,
                    'same_user' => $sameUser,
                    'csrf_token' => csrf_token(),
                    'redirect_url' => $dashboardUrl,
                    'message' => $sameUser
                        ? 'Sesi SSO Authentik berhasil diperbarui.'
                        : 'Anda masuk dengan akun berbeda. Halaman akan dialihkan ke dashboard akun baru.',
                ]);
            }

            return redirect()->intended($dashboardUrl);
        } catch (OidcAuthenticationException $e) {
            return $this->failureResponse($e->getMessage(), $isPopup);
        }
    }

    /**
     * Lightweight endpoint polled by Pre-Submit Session Guard & tab visibility listener
     * for Authentik OIDC sessions.
     */
    public function sessionStatus(Request $request): JsonResponse
    {
        if (!Auth::check()) {
            return response()->json([
                'authenticated' => false,
                'code' => 'AUTHENTIK_SESSION_EXPIRED',
                'message' => 'Sesi SSO Authentik Anda telah berakhir sehingga data Anda belum tersimpan. Silakan perbarui sesi Anda.',
                'csrf_token' => csrf_token(),
                'login_url' => route('login'),
                'popup_url' => route('authentik.redirect', ['popup' => 1]),
            ], 401);
        }

        return response()->json([
            'authenticated' => true,
            'oidc_synced' => (bool) $request->session()->get('authentik_oidc_authenticated', false),
            'csrf_token' => csrf_token(),
            'expires_at' => $request->session()->get('authentik_token_expires_at'),
            'user_id' => Auth::id(),
        ]);
    }

    /**
     * Return appropriate failure response for either normal browser redirect or popup re-auth mode.
     */
    protected function failureResponse(string $message, bool $isPopup): RedirectResponse|View
    {
        if ($isPopup) {
            return $this->popupCallbackView([
                'type' => 'AUTHENTIK_REAUTH_RESULT',
                'authenticated' => false,
                'message' => $message,
                'csrf_token' => csrf_token(),
            ]);
        }

        return redirect()->route('login')->with('error', $message);
    }

    /**
     * Render the lightweight popup callback view that notifies the parent window via postMessage.
     */
    protected function popupCallbackView(array $payload): View
    {
        return view('auth.authentik-popup-callback', [
            'payload' => $payload,
        ]);
    }

    /**
     * Resolve default dashboard URL based on SIPAKAR user role.
     */
    protected function dashboardUrlForRole(?string $role): string
    {
        return match ($role) {
            'Administrator' => route('admin.dashboard'),
            'Supervisor' => route('supervisor.dashboard'),
            'Operator' => route('operator.dashboard'),
            default => route('dashboard'),
        };
    }
}
