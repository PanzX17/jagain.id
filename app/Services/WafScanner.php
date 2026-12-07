<?php

namespace App\Services;

use App\Models\ScanHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Single scanning pipeline used by both the dashboard and the external API:
 * normalize -> FastAPI Random Forest (or regex fallback when it is offline) -> store -> unified result.
 */
class WafScanner
{
    private string $aiUrl;
    private float $timeout;

    public function __construct()
    {
        $this->aiUrl = rtrim((string) config('waf.ai_url'), '/');
        $this->timeout = (float) config('waf.ai_timeout', 3);
    }

    /**
     * Scan one raw string (form field, query value, header...).
     */
    public function scanPayload(string $payload, array $meta): array
    {
        $result = $this->classify($payload);

        return $this->store($result, $payload, $meta);
    }

    /**
     * Scan a full HTTP request: path + query string + body are inspected together.
     *
     * Scheme, host and port are deliberately left out: they are not visitor input, and full URLs such as
     * "http://127.0.0.1:8090/" look like the links inside XSS payloads in the training data, which made
     * the model block harmless requests.
     */
    public function inspectRequest(string $url, string $method, string $query, string $body, array $meta): array
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        if ($query === '' && ($urlQuery = parse_url($url, PHP_URL_QUERY))) {
            $query = $urlQuery; // caller put the query string inside the URL
        }
        $parts = array_filter(
            [$query, $path !== '/' ? $path : '', in_array(trim($body), ['{}', '[]'], true) ? '' : $body],
            fn ($p) => trim($p) !== ''
        );
        $combined = implode(' ', $parts) ?: ($path ?: '/');

        $result = $this->classify($combined);
        $meta['endpoint'] = $path ?: ($meta['endpoint'] ?? '/');
        $meta['method'] = strtoupper($method) ?: 'GET';

        $stored = $this->store($result, $combined, $meta);
        $stored['url'] = $url;

        return $stored;
    }

    /** Aturan regex saja, untuk menyaring path kunjungan tanpa input. */
    public static function looksSuspicious(string $text): bool
    {
        return self::category(self::normalize($text)) !== null;
    }

    /**
     * Decode URL-encoded input (e.g. "admin%27%20OR%201%3D1--") so the model sees the same tokens
     * the target application would. Decoded up to twice to catch %2527-style double encoding.
     * Mirrors normalize_payload() in backend/main.py.
     */
    public static function normalize(string $payload): string
    {
        $decoded = $payload;
        for ($i = 0; $i < 2; $i++) {
            $next = urldecode($decoded);
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;
        }

        return trim($decoded);
    }

    /**
     * Real connectivity of the two dependencies shown in the header.
     */
    public function health(): array
    {
        $ai = ['online' => false, 'model_loaded' => false];
        try {
            $res = Http::timeout(1.5)->get("{$this->aiUrl}/health");
            if ($res->successful()) {
                $ai = ['online' => true, 'model_loaded' => (bool) $res->json('model_loaded')];
            }
        } catch (\Throwable $e) {
            // offline: keep defaults
        }

        try {
            DB::connection()->getPdo();
            $db = true;
        } catch (\Throwable $e) {
            $db = false;
        }

        return [
            'ai' => $ai,
            'database' => $db,
            'engine' => ($ai['online'] && $ai['model_loaded']) ? 'model' : 'heuristic',
        ];
    }

    private function classify(string $raw): array
    {
        $text = self::normalize($raw);
        $started = microtime(true);

        try {
            $res = Http::timeout($this->timeout)->post("{$this->aiUrl}/predict", ['payload' => $text]);
            if ($res->successful()) {
                $data = $res->json();
                $prediction = (int) $data['prediction'];

                return $this->result(
                    $prediction,
                    $prediction === 1 ? ($data['attack_type'] ?? self::category($text)) : 'Normal Traffic',
                    (float) $data['confidence_score'],
                    (float) ($data['inspection_time_ms'] ?? (microtime(true) - $started) * 1000),
                    'model'
                );
            }
        } catch (\Throwable $e) {
            Log::info('FastAPI unreachable, using heuristic fallback: ' . $e->getMessage());
        }

        return $this->heuristic($text, $started);
    }

    /**
     * Regex fallback used only while the FastAPI model is offline. Its verdicts are
     * marked engine=heuristic so they are never mistaken for model output.
     */
    private function heuristic(string $text, float $started): array
    {
        $category = self::category($text);
        $isThreat = $category !== null;

        return $this->result(
            $isThreat ? 1 : 0,
            $category ?? 'Normal Traffic',
            $isThreat ? 90.0 : 60.0, // fixed: regex rules have no calibrated probability
            (microtime(true) - $started) * 1000,
            'heuristic'
        );
    }

    /**
     * Attack family for a payload, or null when no rule matches. Same rules as detect_attack_category() in main.py.
     */
    private static function category(string $text): ?string
    {
        if (preg_match('/<script|javascript:|on(error|load)\s*=|<img|<svg|<iframe|alert\s*\(|document\.cookie|prompt\s*\(|confirm\s*\(/i', $text)) {
            return 'Cross-Site Scripting (XSS)';
        }
        if (preg_match("/select\s+|union\s+|insert\s+into|update\s+|drop\s+table|--|information_schema|sleep\s*\(|benchmark\s*\(|'\s*or\s+'|'\s*or\s+1\s*=\s*1|or\s+true|admin'\s*--/i", $text)) {
            return 'SQL Injection';
        }
        if (str_contains($text, '../') || str_contains($text, '..\\') || stripos($text, '/etc/passwd') !== false) {
            return 'Path Traversal';
        }

        return null;
    }

    private function result(int $prediction, string $type, float $confidence, float $ms, string $engine): array
    {
        if ($prediction === 1 && $type === 'Normal Traffic') {
            $type = 'Anomalous Web Payload';
        }

        $risk = 'SAFE';
        if ($prediction === 1) {
            $risk = $confidence >= 90 ? 'CRITICAL' : ($confidence >= 70 ? 'HIGH' : 'MEDIUM');
        }

        return [
            'prediction' => $prediction,
            'attack_type' => $type,
            'action' => $prediction === 1 ? 'BLOCKED' : 'ALLOWED',
            'risk_level' => $risk,
            'confidence_score' => round($confidence, 2),
            'inspection_time_ms' => round($ms, 2),
            'engine' => $engine,
            'mitigation_advice' => self::mitigation($prediction, $type),
        ];
    }

    private static function mitigation(int $prediction, string $type): string
    {
        if ($prediction === 0) {
            return 'Tidak ada pola serangan terdeteksi. Permintaan boleh diteruskan ke aplikasi.';
        }

        return match (true) {
            str_contains($type, 'SQL') => 'Gunakan prepared statement / query builder berparameter, jangan menyambung input ke string SQL. Batasi hak akun database aplikasi.',
            str_contains($type, 'XSS') => 'Encode output sesuai konteks (HTML, atribut, JavaScript), aktifkan Content-Security-Policy, dan set cookie sesi dengan HttpOnly.',
            str_contains($type, 'Path') => 'Normalisasi path lalu pastikan tetap berada di direktori yang diizinkan. Gunakan daftar nama file yang diizinkan, bukan input mentah.',
            default => 'Payload tidak lazim menurut model. Tinjau log permintaan ini dan validasi input sesuai format yang diharapkan.',
        };
    }

    private function store(array $result, string $payload, array $meta): array
    {
        $result['ip_address'] = $meta['ip_address'] ?? null;
        $result['endpoint'] = $meta['endpoint'] ?? null;
        $result['method'] = $meta['method'] ?? null;
        $result['log_id'] = null;
        $result['created_at'] = null;

        try {
            $row = ScanHistory::create([
                'ip_address' => $meta['ip_address'] ?? '0.0.0.0',
                'device_id' => $meta['device_id'] ?? null,
                'endpoint' => mb_substr($meta['endpoint'] ?? '/', 0, 255),
                'method' => $meta['method'] ?? null,
                'payload' => $payload,
                'attack_type' => $result['attack_type'],
                'prediction' => $result['prediction'],
                'confidence' => $result['confidence_score'],
                'action' => $result['action'],
                'engine' => $result['engine'],
                'source' => $meta['source'] ?? null,
                'user_id' => $meta['user_id'] ?? null,
                'api_client_id' => $meta['api_client_id'] ?? null,
            ]);
            $result['log_id'] = $row->id;
            $result['created_at'] = $row->created_at->toIso8601String();
        } catch (\Throwable $e) {
            Log::warning('Failed saving scan history: ' . $e->getMessage());
        }

        return ['status' => 'success'] + $result;
    }
}
