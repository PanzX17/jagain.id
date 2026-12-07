<?php

namespace App\Services;

use App\Models\ApiClient;
use App\Models\IpBlock;
use App\Models\ScanHistory;
use App\Models\SiteVisitor;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Pelacakan pengunjung website terhubung dan blokir bertingkat:
 * peringatan (hanya notifikasi) -> blokir sementara -> blokir tetap bila mengulang.
 */
class VisitorGuard
{
    public const ATTACK_WINDOW_MIN = 10;
    public const TEMP_MINUTES = 30;
    public const THROTTLE_MINUTES = 10;

    /** Cookie perangkat bila ada; klien tanpa cookie (bot, curl) dikenali dari user agent. */
    public static function identity(?string $deviceId, ?string $userAgent): string
    {
        return preg_match('/^[a-f0-9]{16,32}$/', (string) $deviceId)
            ? $deviceId
            : 'ua-' . substr(hash('sha256', (string) $userAgent), 0, 12);
    }

    /**
     * Catat satu request dan kembalikan blokir yang berlaku (termasuk peringatan), atau null.
     *
     * @return array{0: SiteVisitor, 1: ?IpBlock}
     */
    public function visit(ApiClient $client, string $ip, string $device, ?string $userAgent, ?string $ownerToken, bool $loginAttempt): array
    {
        $visitor = SiteVisitor::firstOrCreate(
            ['api_client_id' => $client->id, 'ip_address' => $ip, 'device_id' => $device],
            ['user_agent' => mb_substr((string) $userAgent, 0, 255)]
        );
        $trusted = $ownerToken && $client->owner_token_hash && hash_equals($client->owner_token_hash, hash('sha256', $ownerToken));
        $visitor->forceFill(['last_seen_at' => now(), 'trusted' => (bool) $trusted])->save();
        $visitor->increment('requests');

        if ($trusted) {
            return [$visitor, null];
        }
        if ($rule = $this->rule($client, $ip, $device)) {
            return [$visitor, $rule->kind === 'allow' ? null : $rule];
        }

        $key = "guard:{$client->id}:{$ip}:{$device}";
        if ($loginAttempt) {
            RateLimiter::hit("{$key}:login", 300);
            if (RateLimiter::attempts("{$key}:login") >= $client->login_limit) {
                RateLimiter::clear("{$key}:login");

                return [$visitor, $this->escalate($client, $ip, $device, 'Percobaan login berulang (brute force)')];
            }
        }
        RateLimiter::hit("{$key}:rate", 60);
        if (RateLimiter::attempts("{$key}:rate") > $client->rate_limit) {
            RateLimiter::clear("{$key}:rate");

            return [$visitor, $this->block($client, $ip, $device, 'throttle', 'auto', 'Terlalu banyak request (mirip bot)', self::THROTTLE_MINUTES)];
        }

        return [$visitor, null];
    }

    /** Dipanggil setelah sebuah serangan tercatat. Mengembalikan blokir baru bila ambangnya tercapai. */
    public function recordAttack(ApiClient $client, SiteVisitor $visitor): ?IpBlock
    {
        $visitor->increment('attacks');
        if ($visitor->trusted || $this->rule($client, $visitor->ip_address, $visitor->device_id)?->kind === 'allow') {
            return null;
        }

        // Serangan yang sudah berujung blokir tidak dihitung lagi.
        $lastBlock = IpBlock::where('api_client_id', $client->id)->where('ip_address', $visitor->ip_address)
            ->where('device_id', $visitor->device_id)->whereIn('kind', ['temp', 'permanent'])->latest('id')->first();
        $since = now()->subMinutes(self::ATTACK_WINDOW_MIN);
        if ($lastBlock && $lastBlock->created_at->gt($since)) {
            $since = $lastBlock->created_at;
        }

        $attacks = ScanHistory::where('api_client_id', $client->id)->where('ip_address', $visitor->ip_address)
            ->where('device_id', $visitor->device_id)->where('prediction', 1)->where('created_at', '>=', $since)->count();

        return $attacks >= $client->block_after
            ? $this->escalate($client, $visitor->ip_address, $visitor->device_id, "{$attacks} payload serangan dalam " . self::ATTACK_WINDOW_MIN . ' menit')
            : null;
    }

    public function block(ApiClient $client, string $ip, ?string $device, string $kind, string $source, string $reason, ?int $minutes = null): IpBlock
    {
        // Satu aturan aktif per sasaran. Memasukkan seluruh IP ke daftar aman juga membuka blokir perangkatnya.
        IpBlock::active()->where('api_client_id', $client->id)->where('ip_address', $ip)
            ->when(!($kind === 'allow' && $device === null), fn ($q) => $q->where(fn ($w) => $device === null ? $w->whereNull('device_id') : $w->where('device_id', $device)))
            ->update(['lifted_at' => now()]);

        return IpBlock::create([
            'api_client_id' => $client->id,
            'ip_address' => $ip,
            'device_id' => $device,
            'kind' => $kind,
            'source' => $source,
            'reason' => $reason,
            'expires_at' => $minutes ? now()->addMinutes($minutes) : null,
        ]);
    }

    /** Aturan aktif untuk pengunjung ini: blokir, peringatan, atau daftar aman. */
    public function rule(ApiClient $client, string $ip, string $device): ?IpBlock
    {
        $active = IpBlock::active()->where('api_client_id', $client->id)
            ->where(fn ($q) => $q->where('ip_address', $ip)->orWhere('device_id', $device))
            ->get();

        return IpBlock::effective($active, $ip, $device);
    }

    /** Pelanggaran pertama diblokir sementara; mengulang dalam 7 hari diblokir tetap. */
    private function escalate(ApiClient $client, string $ip, string $device, string $reason): IpBlock
    {
        $repeat = IpBlock::where('api_client_id', $client->id)->where('ip_address', $ip)->where('device_id', $device)
            ->where('source', 'auto')->where('kind', 'temp')->where('created_at', '>=', now()->subDays(7))->exists();

        return $repeat
            ? $this->block($client, $ip, $device, 'permanent', 'auto', $reason)
            : $this->block($client, $ip, $device, 'temp', 'auto', $reason, self::TEMP_MINUTES);
    }
}
