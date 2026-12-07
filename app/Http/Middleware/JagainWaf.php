<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends visitor input to a jagain.id server before the application handles it.
 */
class JagainWaf
{
    private const SENSITIVE = '/pass(word)?|_token|csrf|card|kartu|cvv|cvc|(^|_)nik($|_)/i';

    public function handle(Request $request, Closure $next)
    {
        $url = (string) config('services.jagain.url');
        $key = (string) config('services.jagain.key');

        // api/* is the WAF itself (it would call itself forever); app/* is the signed-in dashboard,
        // where admins submit attack payloads on purpose.
        if ($url === '' || $key === '' || $request->is('api/*', 'app/*')) {
            return $next($request);
        }

        $query = (string) $request->server('QUERY_STRING', '');
        $body = $this->strip($request->isJson() ? $request->json()->all() : $request->post());
        if ($query === '' && $body === []) {
            return $next($request);
        }

        try {
            $verdict = Http::timeout(2)->connectTimeout(2)->acceptJson()
                ->withHeaders(['X-API-Key' => $key])
                ->post(rtrim($url, '/') . '/api/v1/inspect-traffic', [
                    'url' => $request->url(),
                    'method' => $request->method(),
                    'query_params' => $query,
                    'body' => $body === [] ? '' : json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE),
                    'ip_address' => $request->ip(),
                ]);

            if ($verdict->status() !== 200) {
                Log::error('jagain.id membalas HTTP ' . $verdict->status() . ', request diteruskan.');
            } elseif ($verdict->json('action') === 'BLOCKED') {
                return response('Permintaan diblokir. Kode insiden: #' . $verdict->json('log_id'), 403)
                    ->header('Content-Type', 'text/plain; charset=UTF-8');
            }
        } catch (Throwable $e) {
            Log::error('jagain.id tidak terjangkau, request diteruskan: ' . $e->getMessage());
        }

        return $next($request);
    }

    private function strip(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (!preg_match(self::SENSITIVE, (string) $key)) {
                $clean[$key] = is_array($value) ? $this->strip($value) : $value;
            }
        }

        return $clean;
    }
}
