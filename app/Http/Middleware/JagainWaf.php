<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends visitor traffic to a jagain.id server before the application handles it.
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
        if ($url === '' || $key === '' || $request->is('api/*', 'app/*', 'up')) {
            return $next($request);
        }

        // Halaman masuk dan dashboard tidak pernah kena blokir pengunjung, supaya pemilik tidak terkunci.
        $track = !$request->is('login', 'logout', 'dashboard', 'auth/*');

        $query = trim((string) preg_replace('/(^|&)jagain_owner=[^&]*/', '', (string) $request->server('QUERY_STRING', '')), '&');
        $body = $this->strip($request->isJson() ? $request->json()->all() : $request->post());
        if (!$track && $query === '' && $body === []) {
            return $next($request);
        }

        $device = (string) $request->cookies->get('jagain_device', '');
        $owner = (string) ($request->query('jagain_owner') ?: $request->cookies->get('jagain_owner', ''));
        $newDevice = $track && $device === '' ? bin2hex(random_bytes(16)) : null;
        $remember = function ($response) use ($request, $newDevice, $owner) {
            foreach (array_filter(['jagain_device' => $newDevice, 'jagain_owner' => $request->query('jagain_owner') ? $owner : null]) as $name => $value) {
                $response->headers->setCookie(cookie($name, $value, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'lax'));
            }

            return $response;
        };

        $typed = [];

        try {
            $verdict = Http::timeout(2)->connectTimeout(2)->acceptJson()
                ->withHeaders(['X-API-Key' => $key])
                ->post(rtrim($url, '/') . '/api/v1/inspect-traffic', [
                    'url' => $request->url(),
                    'method' => $request->method(),
                    'query_params' => $query,
                    'body' => $body === [] ? '' : json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE),
                    'ip_address' => $request->ip(),
                    'track' => $track,
                    'device_id' => $device,
                    'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                    'owner_token' => $owner,
                ]);

            if ($verdict->status() !== 200) {
                Log::error('jagain.id membalas HTTP ' . $verdict->status() . ', request diteruskan.');
            } elseif ($verdict->json('decoy')) {
                $typed = $this->decoy($request); // aplikasi menjawab "salah" sendiri; payload tidak pernah sampai
            } elseif ($verdict->json('page')) {
                return $remember(response($verdict->json('page'), (int) $verdict->json('page_status', 403))
                    ->header('Content-Type', 'text/html; charset=UTF-8'));
            } elseif ($verdict->json('action') === 'BLOCKED') {
                return $remember(response('Permintaan diblokir. Kode insiden: #' . $verdict->json('log_id'), 403)
                    ->header('Content-Type', 'text/plain; charset=UTF-8'));
            }
        } catch (Throwable $e) {
            Log::error('jagain.id tidak terjangkau, request diteruskan: ' . $e->getMessage());
        }

        $response = $next($request);
        $this->showTyped($request, $typed);

        return $remember($response);
    }

    /** Ganti isi field dengan nilai acak; kembalikan apa yang sebenarnya diketik. */
    private function decoy(Request $request): array
    {
        $typed = [];
        $fields = $request->isJson() ? $request->json() : $request->request;
        foreach ($fields->all() as $key => $value) {
            if (!preg_match('/token|csrf|_method|remember/i', (string) $key)) {
                $typed[$key] = $value;
                $fake = bin2hex(random_bytes(8));
                $fields->set($key, preg_match('/mail/i', (string) $key) ? "{$fake}@example.invalid" : $fake);
            }
        }
        $request->query->replace([]);

        return $typed;
    }

    /** Form yang diisi ulang harus berisi ketikan pengunjung, bukan nilai acak yang membocorkan pengecoh. */
    private function showTyped(Request $request, array $typed): void
    {
        if ($typed === [] || !$request->hasSession() || !$request->session()->has('_old_input')) {
            return;
        }
        $session = $request->session();
        $old = $session->get('_old_input');
        $session->reflash(); // sesi sudah disimpan sekali; tanpa ini pesan errornya ikut hilang
        $session->put('_old_input', array_replace($old, array_intersect_key($typed, $old)));
        $session->save();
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
