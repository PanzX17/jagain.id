<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Model;

class IpBlock extends Model
{
    /** Urutan keparahan: yang paling berat menang bila beberapa berlaku sekaligus. */
    public const SEVERITY = ['warn' => 0, 'throttle' => 1, 'temp' => 2, 'permanent' => 3];

    protected $fillable = ['api_client_id', 'ip_address', 'device_id', 'kind', 'source', 'reason', 'expires_at', 'lifted_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'lifted_at' => 'datetime'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('lifted_at')->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * Blokir perangkat ber-cookie mengikuti perangkatnya walau IP berubah. Klien tanpa cookie
     * ("ua-...") hanya dikenali bersama IP-nya. device_id kosong berarti seluruh IP.
     */
    public function matches(string $ip, string $device): bool
    {
        if ($this->device_id === null) {
            return $this->ip_address === $ip;
        }

        return $this->device_id === $device && (!str_starts_with($device, 'ua-') || $this->ip_address === $ip);
    }

    /**
     * Catatan yang berlaku untuk satu pengunjung. Aturan untuk perangkat lebih spesifik daripada
     * aturan seluruh IP; "allow" (daftar aman) berarti jangan diblokir.
     */
    public static function effective(Collection $active, string $ip, string $device): ?self
    {
        $matches = $active->filter(fn (self $b) => $b->matches($ip, $device));
        $specific = $matches->whereNotNull('device_id');
        $matches = $specific->isNotEmpty() ? $specific : $matches;

        return $matches->firstWhere('kind', 'allow')
            ?? $matches->sortByDesc(fn (self $b) => self::SEVERITY[$b->kind] ?? 0)->first();
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'ip_address' => $this->ip_address,
            'device_id' => $this->device_id,
            'kind' => $this->kind,
            'source' => $this->source,
            'reason' => $this->reason,
            'expires_at' => $this->expires_at?->toIso8601String(),
        ];
    }
}
