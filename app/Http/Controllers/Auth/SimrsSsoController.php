<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\OidcAuthenticationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SimrsSsoLoginRequest;
use App\Services\Auth\Oidc\SimrsOidcService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SimrsSsoController extends Controller
{
    public function __construct(
        protected SimrsOidcService $oidcService
    ) {}

    /**
     * Handle an incoming SIMRS SSO authentication request.
     */
    public function login(SimrsSsoLoginRequest $request): RedirectResponse
    {
        if (!config('simrs_oidc.enabled')) {
            return back()->withErrors([
                'username_simrs' => 'Layanan Login SSO SIMRS sedang dinonaktifkan. Silakan gunakan Akun Lokal.',
            ])->withInput($request->only('username_simrs'));
        }

        try {
            $usernameInput = trim((string) $request->input('username_simrs'));

            // 1. Authenticate against SIMRS OIDC Server via ROPC
            $tokenData = $this->oidcService->authenticate(
                $usernameInput,
                $request->input('password_simrs')
            );

            // 2. Fetch enriched employee profile from UserInfo endpoint (if available)
            $userInfo = null;
            if (!empty($tokenData['access_token'])) {
                $userInfo = $this->oidcService->fetchUserInfo($tokenData['access_token']);
            }

            // 3. Synchronize / JIT Provision user into SIPAKAR with merged claims and UserInfo
            $user = $this->oidcService->syncUser(
                $tokenData,
                $usernameInput,
                $userInfo
            );

            if (!$user->is_active) {
                return back()->withErrors([
                    'username_simrs' => 'Akun Anda dinonaktifkan di SIPAKAR. Silakan hubungi Administrator.',
                ])->withInput($request->only('username_simrs'));
            }

            // 4. Save tokens, OIDC session markers, and expiration into session
            $expiresIn = (int) ($tokenData['expires_in'] ?? 900);
            $nowTimestamp = now()->timestamp;

            // 5. Log in user & regenerate session (abaikan remember lokal saat sinkronisasi sesi OIDC aktif)
            $remember = config('simrs_oidc.sync_session', true) ? false : $request->boolean('remember');
            Auth::login($user, $remember);
            $request->session()->regenerate();

            $request->session()->put([
                'simrs_oidc_authenticated' => true,
                'simrs_login_username' => $usernameInput,
                'simrs_access_token' => $tokenData['access_token'] ?? null,
                'simrs_refresh_token' => $tokenData['refresh_token'] ?? null,
                'simrs_token_expires_in' => $expiresIn,
                'simrs_token_expires_at' => $nowTimestamp + $expiresIn,
                'simrs_last_verified_at' => $nowTimestamp,
            ]);

            // 6. Role-based redirect
            return redirect()->intended($this->dashboardUrlForRole($user->role));

        } catch (OidcAuthenticationException $e) {
            return back()->withErrors([
                'username_simrs' => $e->getMessage(),
            ])->withInput($request->only('username_simrs'));
        }
    }

    /**
     * Lightweight endpoint polled by Pre-Submit Session Guard & tab visibility listener.
     * Passes through VerifySimrsOidcSession middleware on the web stack.
     */
    public function sessionStatus(Request $request): JsonResponse
    {
        if (!Auth::check()) {
            return response()->json([
                'authenticated' => false,
                'code' => 'OIDC_SESSION_EXPIRED',
                'message' => 'Sesi SSO SIMRS Anda telah berakhir sehingga data Anda belum tersimpan. Silakan login kembali untuk melanjutkan.',
                'csrf_token' => csrf_token(),
                'login_url' => route('login'),
            ], 401);
        }

        return response()->json([
            'authenticated' => true,
            'oidc_synced' => (bool) $request->session()->get('simrs_oidc_authenticated', false),
            'csrf_token' => csrf_token(),
            'expires_at' => $request->session()->get('simrs_token_expires_at'),
            'user_id' => Auth::id(),
        ]);
    }

    /**
     * In-page quick re-authentication endpoint used by the Session Expiry Guard modal
     * so users do not lose long form inputs when their OIDC session expires.
     */
    public function reauthenticate(Request $request): JsonResponse
    {
        if (!config('simrs_oidc.enabled')) {
            return response()->json([
                'authenticated' => false,
                'message' => 'Layanan Login SSO SIMRS sedang dinonaktifkan. Silakan gunakan halaman Login Akun Lokal.',
                'csrf_token' => csrf_token(),
            ], 503);
        }

        $validated = $request->validate([
            'username_simrs' => ['required', 'string'],
            'password_simrs' => ['required', 'string'],
            'expected_user_id' => ['nullable', 'integer'],
        ], [], [
            'username_simrs' => 'Username / NIP SIMRS',
            'password_simrs' => 'Kata Sandi SIMRS',
        ]);

        try {
            $usernameInput = trim((string) $validated['username_simrs']);

            $tokenData = $this->oidcService->authenticate(
                $usernameInput,
                $validated['password_simrs']
            );

            $userInfo = null;
            if (!empty($tokenData['access_token'])) {
                $userInfo = $this->oidcService->fetchUserInfo($tokenData['access_token']);
            }

            $user = $this->oidcService->syncUser(
                $tokenData,
                $usernameInput,
                $userInfo
            );

            if (!$user->is_active) {
                return response()->json([
                    'authenticated' => false,
                    'message' => 'Akun Anda dinonaktifkan di SIPAKAR. Silakan hubungi Administrator.',
                    'csrf_token' => csrf_token(),
                ], 403);
            }

            $expiresIn = (int) ($tokenData['expires_in'] ?? 900);
            $nowTimestamp = now()->timestamp;

            Auth::login($user, false);
            $request->session()->regenerate();

            $request->session()->put([
                'simrs_oidc_authenticated' => true,
                'simrs_login_username' => $usernameInput,
                'simrs_access_token' => $tokenData['access_token'] ?? null,
                'simrs_refresh_token' => $tokenData['refresh_token'] ?? null,
                'simrs_token_expires_in' => $expiresIn,
                'simrs_token_expires_at' => $nowTimestamp + $expiresIn,
                'simrs_last_verified_at' => $nowTimestamp,
            ]);

            $expectedUserId = isset($validated['expected_user_id']) ? (int) $validated['expected_user_id'] : null;
            $sameUser = ($expectedUserId === null) || ($expectedUserId === (int) $user->id);

            return response()->json([
                'authenticated' => true,
                'same_user' => $sameUser,
                'csrf_token' => csrf_token(),
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'nip' => $user->nip,
                ],
                'redirect_url' => $this->dashboardUrlForRole($user->role),
                'message' => $sameUser
                    ? 'Sesi SSO SIMRS berhasil diperbarui.'
                    : 'Anda masuk dengan akun berbeda. Halaman akan dialihkan ke dashboard akun baru.',
            ]);
        } catch (OidcAuthenticationException $e) {
            return response()->json([
                'authenticated' => false,
                'message' => $e->getMessage(),
                'errors' => [
                    'password_simrs' => [$e->getMessage()],
                ],
                'csrf_token' => csrf_token(),
            ], 422);
        }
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
