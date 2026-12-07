<?php

namespace App\Http\Controllers;

use App\Models\ScanHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LogController extends Controller
{
    public const TYPES = [
        'SQL Injection',
        'Cross-Site Scripting (XSS)',
        'Path Traversal',
        'Anomalous Web Payload',
        'Normal Traffic',
    ];

    public function index(Request $request): JsonResponse
    {
        $page = $this->filtered($request)
            ->with(['user:id,name', 'apiClient:id,name'])
            ->latest('id')
            ->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map->toLogArray(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->with(['user:id,name', 'apiClient:id,name'])->orderBy('id');
        $filename = 'jagain-log-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows characters correctly
            fputcsv($out, ['id', 'waktu', 'ip', 'method', 'endpoint', 'payload', 'klasifikasi', 'keyakinan', 'tindakan', 'mesin', 'sumber', 'pengguna']);

            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $r) {
                    fputcsv($out, array_map([self::class, 'csvSafe'], [
                        $r->id, $r->created_at?->format('Y-m-d H:i:s'), $r->ip_address, $r->method, $r->endpoint,
                        $r->payload, $r->attack_type, $r->confidence, $r->action, $r->engine, $r->apiClient?->name ?? $r->source, $r->user?->name,
                    ]));
                }
            });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Hanya log milik sendiri; log pelanggan tidak ikut terhapus. */
    public function clear(Request $request): JsonResponse
    {
        $deleted = ScanHistory::visibleTo($request->user())->delete();

        return response()->json(['status' => 'success', 'deleted' => $deleted]);
    }

    private function filtered(Request $request): Builder
    {
        $q = trim((string) $request->query('q', ''));
        $type = (string) $request->query('type', '');
        $action = (string) $request->query('action', '');

        $site = (string) $request->query('site', '');

        return ScanHistory::visibleTo($request->user())
            ->when(ctype_digit($site), fn (Builder $b) => $b->where('api_client_id', (int) $site))
            ->when($site === 'none', fn (Builder $b) => $b->whereNull('api_client_id'))
            ->when($q !== '', fn (Builder $b) => $b->where(function (Builder $w) use ($q) {
                $like = '%' . addcslashes($q, '%_\\') . '%';
                $w->where('payload', 'like', $like)
                    ->orWhere('ip_address', 'like', $like)
                    ->orWhere('endpoint', 'like', $like);
                if (ctype_digit($q)) {
                    $w->orWhere('id', (int) $q);
                }
            }))
            ->when(in_array($type, self::TYPES, true), fn (Builder $b) => $b->where('attack_type', $type))
            ->when(in_array($action, ['BLOCKED', 'ALLOWED'], true), fn (Builder $b) => $b->where('action', $action));
    }

    /**
     * Payloads are attacker-controlled: neutralise spreadsheet formula injection (=, +, -, @).
     */
    private static function csvSafe($value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }
}
