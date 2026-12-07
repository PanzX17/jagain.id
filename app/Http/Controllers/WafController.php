<?php

namespace App\Http\Controllers;

use App\Models\ApiClient;
use App\Models\IpBlock;
use App\Models\ScanHistory;
use App\Models\User;
use App\Services\VisitorGuard;
use App\Services\WafScanner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WafController extends Controller
{
    public function __construct(private WafScanner $scanner)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        if ($user->needsPlan()) {
            return redirect()->route('plans'); // pilih paket dulu (simulasi), baru dashboard
        }
        $metricsPath = config('waf.metrics_path');
        $metrics = is_file($metricsPath) ? json_decode((string) file_get_contents($metricsPath), true) : null;

        return view('dashboard', [
            'metrics' => $metrics,
            'users' => Gate::allows('users.view') ? User::orderBy('id')->get() : collect(),
            // Hanya angka agregat per akun; isi log dan daftar website pelanggan tidak ikut.
            'siteUsage' => Gate::allows('users.view')
                ? ApiClient::selectRaw('created_by, COUNT(*) as sites, SUM(request_count) as requests, MAX(last_used_at) as last_used')
                    ->groupBy('created_by')->get()->keyBy('created_by')
                : collect(),
            'roles' => config('waf.roles'),
            'permissions' => config('waf.permissions'),
            'apiKeyConfigured' => (string) config('waf.api_key') !== '',
            'roleLabel' => config('waf.roles.' . $user->role, $user->role),
        ]);
    }

    // ── Dashboard (session auth + CSRF) ─────────────────────────────

    public function scan(Request $request): JsonResponse
    {
        $data = $request->validate(['payload' => ['required', 'string', 'max:20000']]);

        return response()->json($this->scanner->scanPayload($data['payload'], [
            'ip_address' => $request->ip(),
            'endpoint' => '/dashboard/scan',
            'source' => 'dashboard',
            'user_id' => $request->user()->id,
        ]));
    }

    public function inspect(Request $request): JsonResponse
    {
        $data = $this->validateInspect($request);

        return response()->json($this->scanner->inspectRequest(
            $data['url'] ?? '', $data['method'] ?? 'GET', $data['query_params'] ?? '', $data['body'] ?? '',
            [
                'ip_address' => $data['ip_address'] ?? $request->ip(),
                'source' => 'dashboard',
                'user_id' => $request->user()->id,
            ]
        ));
    }

    // ── Public API for external websites (X-API-Key) ────────────────

    public function apiScan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'payload' => ['required', 'string', 'max:20000'],
            'endpoint' => ['nullable', 'string', 'max:255'],
            'ip_address' => ['nullable', 'ip'],
        ]);

        return response()->json($this->scanner->scanPayload($data['payload'], [
            'ip_address' => $data['ip_address'] ?? $request->ip(),
            'endpoint' => $data['endpoint'] ?? '/',
            'source' => 'api',
        ] + $this->siteMeta($request)));
    }

    /**
     * Dengan "track": true (middleware terbaru) pengunjung ikut dilacak dan bisa diblokir; balasannya
     * memuat "page" (HTML) yang tinggal ditampilkan website. Tanpa itu perilakunya seperti semula.
     */
    public function apiInspect(Request $request, VisitorGuard $guard): JsonResponse
    {
        $data = $this->validateInspect($request);
        $extra = $request->validate([
            'track' => ['nullable', 'boolean'],
            'device_id' => ['nullable', 'string', 'max:64'],
            'user_agent' => ['nullable', 'string', 'max:1000'],
            'owner_token' => ['nullable', 'string', 'max:100'],
        ]);
        $client = $request->attributes->get('api_client');
        $ip = $data['ip_address'] ?? $request->ip();
        $url = $data['url'] ?? '';
        $query = $data['query_params'] ?? '';
        $body = $data['body'] ?? '';
        $method = strtoupper($data['method'] ?? 'GET');
        $meta = ['ip_address' => $ip, 'source' => 'api'] + $this->siteMeta($request);

        // Serangan di form login: website diminta menjawab "email atau kata sandi salah" seperti biasa.
        $decoy = $method === 'POST' && preg_match('#(log-?in|sign-?in|masuk)(\.php)?/?$#i', (string) parse_url($url, PHP_URL_PATH)) === 1;

        if (!$client || empty($extra['track'])) {
            $result = $this->scanner->inspectRequest($url, $method, $query, $body, $meta);

            return response()->json($result + ($decoy && $result['prediction'] === 1 ? ['decoy' => true] : []));
        }

        $device = VisitorGuard::identity($extra['device_id'] ?? null, $extra['user_agent'] ?? null);
        $path = (string) parse_url($url, PHP_URL_PATH);
        $loginAttempt = $method === 'POST' && preg_match('#(log-?in|sign-?in|masuk|auth)#i', $path) === 1;
        [$visitor, $block] = $guard->visit($client, $ip, $device, $extra['user_agent'] ?? null, $extra['owner_token'] ?? null, $loginAttempt);

        if ($block) {
            if ($block->kind === 'warn') {
                $block->update(['lifted_at' => now()]); // peringatan tampil satu kali
            }

            return $this->blockedVisitor($block, $ip);
        }

        // Kunjungan biasa tanpa input tidak dicatat sebagai log, kecuali alamatnya sendiri mencurigakan.
        $hasInput = trim($query) !== '' || !in_array(trim($body), ['', '{}', '[]'], true);
        if (!$hasInput && !WafScanner::looksSuspicious($path)) {
            return response()->json(['status' => 'success', 'action' => 'ALLOWED', 'prediction' => 0, 'log_id' => null]);
        }

        $result = $this->scanner->inspectRequest($url, $method, $query, $body, $meta + ['device_id' => $device]);
        if ($result['prediction'] !== 1) {
            return response()->json($result);
        }
        if ($new = $guard->recordAttack($client, $visitor)) {
            return $this->blockedVisitor($new, $ip, $result);
        }

        return response()->json($result + $this->page('reject', $ip, $result['log_id']) + ($decoy ? ['decoy' => true] : []));
    }

    private function blockedVisitor(IpBlock $block, string $ip, array $result = []): JsonResponse
    {
        return response()->json(array_merge(['status' => 'success', 'prediction' => 0, 'log_id' => null], $result, [
            'action' => 'BLOCKED',
            'block' => $block->toApiArray(),
        ], $this->page($block->kind, $ip, 'B' . $block->id, $block->expires_at)));
    }

    private function page(string $kind, string $ip, $code, $until = null): array
    {
        return [
            'page' => view('blockpage', compact('kind', 'ip', 'code', 'until'))->render(),
            'page_status' => $kind === 'throttle' ? 429 : 403,
        ];
    }

    private function siteMeta(Request $request): array
    {
        $client = $request->attributes->get('api_client');

        return ['api_client_id' => $client?->id, 'user_id' => $client?->created_by];
    }

    /**
     * Connection test for website owners: confirms the URL and API key work without scanning anything.
     */
    public function apiPing(Request $request): JsonResponse
    {
        $client = $request->attributes->get('api_client');

        return response()->json([
            'status' => 'ok',
            'service' => 'jagain.id',
            'client' => $client?->name,
            'engine' => $this->scanner->health()['engine'],
            'server_time' => now()->toIso8601String(),
        ]);
    }

    // ── Telemetry ───────────────────────────────────────────────────

    public function stats(Request $request): JsonResponse
    {
        $logs = fn () => ScanHistory::visibleTo($request->user());
        $total = $logs()->count();
        $blocked = $logs()->where('prediction', 1)->count();
        $since24h = now()->subDay();

        $byType = $logs()->where('prediction', 1)
            ->selectRaw('attack_type, COUNT(*) as total')
            ->groupBy('attack_type')
            ->orderByDesc('total')
            ->pluck('total', 'attack_type');

        return response()->json([
            'total' => $total,
            'blocked' => $blocked,
            'allowed' => $total - $blocked,
            'last_24h' => [
                'total' => $logs()->where('created_at', '>=', $since24h)->count(),
                'blocked' => $logs()->where('created_at', '>=', $since24h)->where('prediction', 1)->count(),
            ],
            'by_type' => $byType,
            'daily' => $this->dailyCounts($logs(), 7),
            'recent' => $logs()->with(['user:id,name', 'apiClient:id,name'])->latest('id')->limit(8)->get()->map->toLogArray(),
        ]);
    }

    public function health(): JsonResponse
    {
        return response()->json($this->scanner->health());
    }

    private function validateInspect(Request $request): array
    {
        $data = $request->validate([
            'url' => ['nullable', 'string', 'max:2048'],
            'method' => ['nullable', 'string', 'in:GET,POST,PUT,PATCH,DELETE,get,post,put,patch,delete'],
            'query_params' => ['nullable', 'string', 'max:20000'],
            'body' => ['nullable', 'string', 'max:20000'],
            'ip_address' => ['nullable', 'ip'],
        ]);

        if (trim(($data['url'] ?? '') . ($data['query_params'] ?? '') . ($data['body'] ?? '')) === '') {
            abort(response()->json([
                'status' => 'error',
                'message' => 'Isi minimal salah satu: URL, query string, atau body.',
            ], 422));
        }

        return $data;
    }

    /**
     * Blocked / allowed per day for the last $days days (oldest first), zero-filled.
     */
    private function dailyCounts(Builder $logs, int $days): array
    {
        $start = now()->startOfDay()->subDays($days - 1);
        $buckets = [];
        for ($i = 0; $i < $days; $i++) {
            $buckets[$start->copy()->addDays($i)->toDateString()] = ['blocked' => 0, 'allowed' => 0];
        }

        $logs->where('created_at', '>=', $start)
            ->get(['created_at', 'prediction'])
            ->each(function ($row) use (&$buckets) {
                $day = $row->created_at->toDateString();
                if (isset($buckets[$day])) {
                    $buckets[$day][$row->prediction === 1 ? 'blocked' : 'allowed']++;
                }
            });

        $out = [];
        foreach ($buckets as $date => $c) {
            $out[] = ['date' => $date] + $c;
        }

        return $out;
    }
}
