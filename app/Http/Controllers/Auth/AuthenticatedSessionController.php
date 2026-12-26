<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();
        $url = match ($user->role) {
                'Administrator' => route('admin.dashboard'),
                'Supervisor' => route('supervisor.dashboard'),
                'Operator' => route('operator.dashboard'),
                default => route('dashboard'),
            };

        return redirect()->intended($url);
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        // Trigger Single Logout (SLO) at SIMRS OIDC Server if session contains a legacy refresh token
        $refreshToken = $request->session()->get('simrs_refresh_token');
        $wasAuthentikSession = (bool) $request->session()->get('authentik_oidc_authenticated', false);

        if ($refreshToken && config('simrs_oidc.enabled')) {
            app(\App\Services\Auth\Oidc\SimrsOidcService::class)->revokeToken($refreshToken);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        if (
            $wasAuthentikSession
            && config('authentik_oidc.enabled', false)
            && config('authentik_oidc.slo_enabled', false)
            && config('authentik_oidc.end_session_url')
        ) {
            return redirect()->away((string) config('authentik_oidc.end_session_url'));
        }

        return redirect('/');
    }
}
