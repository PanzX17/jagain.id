<?php

namespace App\Http\Controllers;

use App\Models\ScanHistory;
use App\Models\User;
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
            'api_client_id' => $request->attributes->get('api_client')?->id,
        ]));
    }

    public function apiInspect(Request $request): JsonResponse
    {
        $data = $this->validateInspect($request);

        return response()->json($this->scanner->inspectRequest(
            $data['url'] ?? '', $data['method'] ?? 'GET', $data['query_params'] ?? '', $data['body'] ?? '',
            [
                'ip_address' => $data['ip_address'] ?? $request->ip(),
                'source' => 'api',
                'api_client_id' => $request->attributes->get('api_client')?->id,
            ]
        ));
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
