<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protects the public /api/v1/* endpoints that external websites call (header X-API-Key).
 *
 * Accepted keys:
 *  - a per-website key created on the "Integrasi API" page (recommended; shows up in logs as that site)
 *  - the global WAF_API_KEY from .env (single shared key, kept for simple setups)
 * Without any key configured at all, the API is open only when APP_ENV=local.
 */
class VerifyWafApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header('X-API-Key');
        $globalKey = (string) config('waf.api_key');

        if ($key !== '') {
            if ($globalKey !== '' && hash_equals($globalKey, $key)) {
                return $next($request);
            }
            if ($client = ApiClient::findActiveByKey($key)) {
                $request->attributes->set('api_client', $client);
                $client->forceFill(['last_used_at' => now()])->save();
                $client->increment('request_count');

                return $next($request);
            }

            return $this->deny('API key tidak valid atau website sudah dinonaktifkan.', 401);
        }

        $nothingConfigured = $globalKey === '' && !ApiClient::where('enabled', true)->exists();
        if ($nothingConfigured && app()->environment('local')) {
            return $next($request);
        }

        return $nothingConfigured
            ? $this->deny('Belum ada API key yang dikonfigurasi di server jagain.id.', 503)
            : $this->deny('Header X-API-Key wajib dikirim.', 401);
    }

    private function deny(string $message, int $status): Response
    {
        return response()->json(['status' => 'error', 'message' => $message], $status);
    }
}
