<?php

namespace App\Http\Controllers;

use App\Models\ApiClient;
use App\Models\HealthCheck;
use App\Models\IpBlock;
use App\Models\ScanHistory;
use App\Models\SiteVisitor;
use App\Services\VisitorGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Pemantauan website milik sendiri. Akun lain, termasuk admin, mendapat 404. */
class SiteMonitorController extends Controller
{
    /** Kondisi tiap website dan daftar notifikasi, dipakai dashboard dan pop-up. */
    public function overview(Request $request): JsonResponse
    {
        $sites = [];
        $alerts = [];
        foreach (ApiClient::ownedBy($request->user())->where('enabled', true)->orderBy('id')->get() as $client) {
            $since = now()->subMinutes(VisitorGuard::ATTACK_WINDOW_MIN);
            $recent = ScanHistory::where('api_client_id', $client->id)->where('prediction', 1)->where('created_at', '>=', $since)
                ->get(['ip_address', 'device_id', 'created_at']);
            $checks = HealthCheck::where('api_client_id', $client->id)->latest('checked_at')->latest('id')->limit(30)->get()->reverse()->values();
            $last = $checks->last();
            $down = $last && !$last->up;
            $attacked = $recent->count() >= $client->warn_after;

            $points = $checks->map(fn (HealthCheck $c) => [
                'at' => $c->checked_at->toIso8601String(),
                'up' => $c->up,
                'ms' => $c->response_ms,
                'attacks' => ScanHistory::where('api_client_id', $client->id)->where('prediction', 1)
                    ->whereBetween('created_at', [$c->checked_at->copy()->subMinute(), $c->checked_at])->count(),
            ]);

            $sites[] = [
                'id' => $client->id,
                'name' => $client->name,
                'domain' => $client->domain,
                'status' => $down ? 'down' : ($attacked ? 'attacked' : ($last ? 'normal' : 'unchecked')),
                'attacks' => $recent->count(),
                'response_ms' => $last?->response_ms,
                'points' => $points,
            ];

            $base = ['site_id' => $client->id, 'site' => $client->name];
            if ($down) {
                $first = HealthCheck::where('api_client_id', $client->id)->where('up', true)->latest('checked_at')->value('checked_at');
                $alerts[] = $base + ['id' => "down-{$client->id}-" . ($first ? strtotime((string) $first) : 0), 'level' => 'danger',
                    'message' => "{$client->name} tidak bisa diakses.", 'ip' => null];
            } elseif ($last && $checks->count() > 1 && !$checks[$checks->count() - 2]->up) {
                $alerts[] = $base + ['id' => "up-{$client->id}-{$last->id}", 'level' => 'ok', 'message' => "{$client->name} sudah normal kembali.", 'ip' => null];
            }

            if ($attacked) {
                [$ip, $count] = [$recent->countBy('ip_address')->sortDesc()->keys()->first(), $recent->count()];
                // Id berubah tiap jendela 10 menit supaya pop-up tidak muncul terus untuk serangan yang sama.
                $bucket = intdiv(now()->timestamp, 600);
                $alerts[] = $base + ['id' => "attack-{$client->id}-{$ip}-{$bucket}", 'level' => 'danger',
                    'message' => "{$client->name} sedang diserang: {$count} serangan, terbanyak dari {$ip}.", 'ip' => $ip];

                // Banyak "perangkat baru" menyerang dari satu IP = kemungkinan cookie dihapus berulang.
                foreach ($recent->groupBy('ip_address') as $address => $rows) {
                    if ($rows->pluck('device_id')->unique()->count() >= 3) {
                        $alerts[] = $base + ['id' => "rotate-{$client->id}-{$address}-{$bucket}", 'level' => 'warn',
                            'message' => "{$client->name}: banyak perangkat baru menyerang dari {$address}. Pertimbangkan blokir seluruh IP.", 'ip' => (string) $address];
                    }
                }
            }

            foreach (IpBlock::active()->where('api_client_id', $client->id)->where('source', 'auto')->where('created_at', '>=', $since)->get() as $b) {
                $alerts[] = $base + ['id' => "block-{$b->id}", 'level' => 'warn',
                    'message' => "{$client->name}: {$b->ip_address} diblokir otomatis. {$b->reason}.", 'ip' => $b->ip_address];
            }
        }

        return response()->json(['sites' => $sites, 'alerts' => $alerts]);
    }

    public function visitors(Request $request, ApiClient $client): JsonResponse
    {
        $this->authorizeOwner($request, $client);
        $blocks = IpBlock::active()->where('api_client_id', $client->id)->latest('id')->get();
        $visitors = SiteVisitor::where('api_client_id', $client->id)->orderByDesc('last_seen_at')->limit(200)->get();

        return response()->json([
            'rules' => $client->only(['warn_after', 'block_after', 'login_limit', 'rate_limit']),
            'blocks' => $blocks->map->toApiArray(),
            'visitors' => $visitors->map(fn (SiteVisitor $v) => [
                'ip_address' => $v->ip_address,
                'device_id' => $v->device_id,
                'user_agent' => $v->user_agent,
                'requests' => $v->requests,
                'attacks' => $v->attacks,
                'trusted' => $v->trusted,
                'last_seen_at' => $v->last_seen_at?->toIso8601String(),
                'block' => $v->trusted ? null : $blocks->first(fn (IpBlock $b) => $b->matches($v->ip_address, $v->device_id))?->toApiArray(),
            ]),
        ]);
    }

    public function block(Request $request, ApiClient $client, VisitorGuard $guard): JsonResponse
    {
        $this->authorizeOwner($request, $client);
        $data = $request->validate([
            'ip_address' => ['required', 'ip'],
            'device_id' => ['nullable', 'string', 'max:40'],
            'kind' => ['required', Rule::in(['warn', 'temp', 'permanent'])],
            'minutes' => ['required_if:kind,temp', 'nullable', Rule::in([30, 60, 1440])],
            'all_sites' => ['nullable', 'boolean'],
        ]);

        $targets = empty($data['all_sites']) ? collect([$client]) : ApiClient::ownedBy($request->user())->get();
        foreach ($targets as $site) {
            $guard->block($site, $data['ip_address'], $data['device_id'] ?? null, $data['kind'], 'manual', 'Ditindak pemilik website',
                $data['kind'] === 'temp' ? (int) $data['minutes'] : null);
        }

        return response()->json(['status' => 'success', 'sites' => $targets->count()], 201);
    }

    public function unblock(Request $request, ApiClient $client, IpBlock $block): JsonResponse
    {
        $this->authorizeOwner($request, $client);
        abort_unless($block->api_client_id === $client->id, 404);
        $block->update(['lifted_at' => now()]);

        return response()->json(['status' => 'success']);
    }

    public function rules(Request $request, ApiClient $client): JsonResponse
    {
        $this->authorizeOwner($request, $client);
        $client->update($request->validate([
            'warn_after' => ['required', 'integer', 'min:1', 'max:100'],
            'block_after' => ['required', 'integer', 'min:1', 'max:100'],
            'login_limit' => ['required', 'integer', 'min:3', 'max:1000'],
            'rate_limit' => ['required', 'integer', 'min:10', 'max:10000'],
        ]));

        return response()->json(['status' => 'success']);
    }

    /** Link yang menandai perangkat pemilik agar tidak ikut terblokir. Token hanya ditampilkan sekali. */
    public function ownerLink(Request $request, ApiClient $client): JsonResponse
    {
        $this->authorizeOwner($request, $client);
        $token = Str::random(40);
        $client->forceFill(['owner_token_hash' => hash('sha256', $token)])->save();

        $site = $client->domain ?: 'website-anda.com';
        $site = preg_match('#^https?://#i', $site) ? $site : "https://{$site}";

        return response()->json(['link' => rtrim($site, '/') . "/?jagain_owner={$token}"]);
    }

    private function authorizeOwner(Request $request, ApiClient $client): void
    {
        abort_unless($client->isOwnedBy($request->user()), 404);
    }
}
