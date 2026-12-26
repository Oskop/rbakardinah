<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

class ForceTrustedProxyHttps
{
    /**
     * Force HTTPS scheme on URL generation only when Request::isSecure() is verified
     * by Laravel's TrustProxies middleware (prevents X-Forwarded-Proto spoofing from LAN
     * and avoids scheme leakage across requests in tests).
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isSecure()) {
            URL::forceScheme('https');
        } else {
            URL::forceScheme(null);
        }

        return $next($request);
    }
}
