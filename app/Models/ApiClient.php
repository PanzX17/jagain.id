<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A website allowed to call the public /api/v1/* endpoints. Each site gets its own key so it can be
 * revoked independently and so logs show which site a request came from.
 */
class ApiClient extends Model
{
    protected $fillable = ['name', 'domain', 'key_prefix', 'key_hash', 'enabled', 'last_used_at', 'request_count', 'created_by'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'last_used_at' => 'datetime',
            'request_count' => 'integer',
        ];
    }

    public static function hashKey(string $key): string
    {
        return hash('sha256', $key);
    }

    /**
     * Create a client and return [client, plainKey]. The plain key is shown once and never stored.
     */
    public static function issue(string $name, ?string $domain, ?int $userId): array
    {
        $key = 'swaf_' . Str::random(40);
        $client = static::create([
            'name' => $name,
            'domain' => $domain,
            'key_prefix' => substr($key, 0, 12),
            'key_hash' => static::hashKey($key),
            'enabled' => true,
            'created_by' => $userId,
        ]);

        return [$client, $key];
    }

    public static function findActiveByKey(string $key): ?self
    {
        // Key milik akun yang dinonaktifkan admin ikut ditolak.
        return static::where('key_hash', static::hashKey($key))
            ->where('enabled', true)
            ->where(fn ($q) => $q->whereNull('created_by')->orWhereHas('creator', fn ($u) => $u->where('status', 'active')))
            ->first();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'domain' => $this->domain,
            'key_prefix' => $this->key_prefix,
            'enabled' => $this->enabled,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'request_count' => $this->request_count,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
