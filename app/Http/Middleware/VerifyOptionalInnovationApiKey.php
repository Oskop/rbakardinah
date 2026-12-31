<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyOptionalInnovationApiKey
{
    public function __construct(
        protected VerifyApiKey $verifyApiKey
    ) {}

    /**
     * Terapkan validasi API Key untuk endpoint Bank Inovasi sesuai konfigurasi
     * config('innovations.api_require_key').
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (config('innovations.api_require_key', true)) {
            return $this->verifyApiKey->handle($request, $next);
        }

        // Mode publik tanpa kewajiban API Key: tetap catat identitas klien jika header token dikirim
        $token = $this->extractOptionalToken($request);
        if (!empty($token)) {
            $client = ApiClient::findByPlainToken($token);
            if ($client && $client->is_active && !$client->isExpired()) {
                $request->attributes->set('api_client', $client);
                $client->recordUsage($request->ip());
            }
        }

        return $next($request);
    }

    protected function extractOptionalToken(Request $request): ?string
    {
        $authHeader = $request->header('Authorization', '');
        if (str_starts_with($authHeader, 'Bearer ')) {
            return trim(substr($authHeader, 7));
        }

        $xApiKey = $request->header('X-API-KEY');
        if (!empty($xApiKey)) {
            return trim($xApiKey);
        }

        if ($request->has('api_key')) {
            return trim((string) $request->query('api_key'));
        }

        return null;
    }
}
