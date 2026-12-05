<?php

namespace App\Http\Controllers;

use App\Jobs\RunSiteScan;
use App\Models\AuditLog;
use App\Models\SiteScan;
use App\Services\SiteScan\TargetGuard;
use App\Services\SiteScan\TargetRejected;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Uji Keamanan Website. Semua rute dijaga ->can('sitescan.run') di routes/web.php (admin saja).
 */
class SiteScanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->recoverStale();

        // Riwayat bersifat per akun: tersimpan di database, jadi tetap ada setelah logout atau browser ditutup.
        return response()->json([
            'data' => SiteScan::with('user:id,name')->where('user_id', $request->user()->id)->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get()->map->toApiArray(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:300'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['string', Rule::in(array_keys(SiteScan::SCOPES))],
            'depth' => ['nullable', 'string', Rule::in(SiteScan::DEPTHS)],
            // Validasi ulang di backend: bukan hanya tombol yang dinonaktifkan di frontend.
            'consent' => ['required', 'accepted'],
        ], [
            'consent.required' => 'Anda harus mencentang pernyataan wewenang sebelum memindai.',
            'consent.accepted' => 'Anda harus mencentang pernyataan wewenang sebelum memindai.',
            'scopes.required' => 'Pilih minimal satu cakupan pemindaian.',
        ]);

        $depth = $data['depth'] ?? 'standar';
        if (in_array('login_enum', $data['scopes'], true) && $depth !== 'menyeluruh') {
            return response()->json(['status' => 'error', 'message' => 'Cakupan "Enumerasi username login" hanya boleh dengan kedalaman Menyeluruh.'], 422);
        }

        try {
            $target = TargetGuard::resolve($data['domain']);
        } catch (TargetRejected $e) {
            AuditLog::record($request->user()->id, 'sitescan.rejected', mb_substr($data['domain'], 0, 255), ['reason' => $e->getMessage()], $request->ip());

            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        $userId = $request->user()->id;
        $lock = Cache::lock("sitescan:start:{$userId}", 10);
        if (!$lock->get()) {
            return response()->json(['status' => 'error', 'message' => 'Permintaan sebelumnya masih diproses. Coba lagi sebentar.'], 429);
        }
        try {
            $this->recoverStale();

            if (SiteScan::where('user_id', $userId)->whereIn('status', SiteScan::ACTIVE)->exists()) {
                return response()->json(['status' => 'error', 'message' => 'Anda masih punya pemindaian yang berjalan. Tunggu sampai selesai (maksimal 1 scan aktif per admin).'], 422);
            }
            $cool = (int) config('sitescan.cooldown_minutes');
            $recent = SiteScan::where('domain', $target['domain'])->where('created_at', '>', now()->subMinutes($cool))->latest('id')->first();
            if ($recent) {
                $wait = max(1, (int) ceil($cool - $recent->created_at->diffInMinutes(now())));

                return response()->json(['status' => 'error', 'message' => "Domain ini baru saja dipindai. Tunggu sekitar {$wait} menit lagi (jeda minimal {$cool} menit per domain)."], 422);
            }

            $scopes = array_values(array_unique($data['scopes']));
            $fields = [
                'user_id' => $userId,
                'domain' => $target['domain'],
                'target_url' => $target['url'],
                'scopes' => $scopes,
                'depth' => $depth,
                'status' => 'queued',
                'stage' => 'Menunggu antrian',
                'progress' => 0,
                'consented_at' => now(),
                'ip_address' => $request->ip(),
                'findings' => null, 'summary' => null, 'tool_versions' => null, 'error' => null, 'started_at' => null, 'finished_at' => null,
            ];
            // Domain yang sama dipindai lagi oleh akun yang sama: perbarui baris riwayat lama, jangan menambah baris baru.
            $existing = SiteScan::where('user_id', $userId)->where('domain', $target['domain'])->latest('id')->first();
            if ($existing) {
                SiteScan::where('user_id', $userId)->where('domain', $target['domain'])->where('id', '!=', $existing->id)->delete();
                $existing->forceFill($fields + [
                    'previous_summary' => $existing->status === 'done' ? $existing->summary : $existing->previous_summary,
                    'scan_count' => ($existing->scan_count ?: 1) + 1,
                    'created_at' => now(),
                ])->save();
                $scan = $existing;
            } else {
                $scan = SiteScan::create($fields);
            }
            AuditLog::record($userId, 'sitescan.requested', $target['domain'], ['scan_id' => $scan->id, 'scopes' => $scopes, 'depth' => $depth, 'consent' => true], $request->ip());
        } finally {
            $lock->release();
        }

        RunSiteScan::dispatch($scan);

        return response()->json(['status' => 'success', 'data' => $scan->toApiArray()], 202);
    }

    public function show(Request $request, SiteScan $scan): JsonResponse
    {
        $this->authorizeOwner($request, $scan);

        return response()->json(['data' => $scan->load('user:id,name')->toApiArray(true)]);
    }

    public function report(Request $request, SiteScan $scan): StreamedResponse
    {
        $this->authorizeOwner($request, $scan);
        $scan->load('user:id,name');
        $body = json_encode(['laporan' => 'Uji Keamanan Website — jagain.id'] + $scan->toApiArray(true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $name = 'jagain-sitescan-' . preg_replace('/[^a-z0-9.-]+/i', '_', $scan->domain) . '-' . $scan->id . '.json';

        return response()->streamDownload(fn () => print($body), $name, ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    /** 404 (bukan 403): admin lain tidak bisa menebak riwayat milik akun ini. */
    private function authorizeOwner(Request $request, SiteScan $scan): void
    {
        abort_unless($scan->user_id === $request->user()->id, 404);
    }

    /** Scan yang "aktif" lebih lama dari batas keras + toleransi dianggap mati (worker berhenti). */
    private function recoverStale(): void
    {
        $limit = (int) config('sitescan.timeout') + 120;
        SiteScan::whereIn('status', SiteScan::ACTIVE)
            ->where('created_at', '<', now()->subSeconds($limit))
            ->update(['status' => 'failed', 'stage' => 'Gagal', 'error' => 'Pemindaian berhenti tanpa laporan (batas waktu terlampaui atau worker antrian tidak berjalan).', 'finished_at' => now()]);
    }
}
