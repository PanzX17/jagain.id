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
    protected $fillable = ['name', 'domain', 'key_prefix', 'key_hash', 'enabled', 'plan_locked', 'last_used_at', 'request_count', 'created_by', 'warn_after', 'block_after', 'login_limit', 'rate_limit'];

    protected $hidden = ['key_hash', 'owner_token_hash'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'plan_locked' => 'boolean',
            'last_used_at' => 'datetime',
            'request_count' => 'integer',
            'warn_after' => 'integer',
            'block_after' => 'integer',
            'login_limit' => 'integer',
            'rate_limit' => 'integer',
        ];
    }

    /** Website milik akun ini. Website tanpa pemilik dikelola admin (operator). */
    public function scopeOwnedBy($query, User $user)
    {
        return $query->where(function ($w) use ($user) {
            $w->where('created_by', $user->id);
            if ($user->isAdmin()) {
                $w->orWhereNull('created_by');
            }
        });
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->created_by === $user->id || ($this->created_by === null && $user->isAdmin());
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

    /**
     * Terapkan batas website paket SEKARANG juga (dipanggil saat paket diganti): yang melebihi batas dimatikan
     * (key-nya langsung ditolak API) dan ditandai plan_locked; saat paket naik, yang terkunci dihidupkan lagi.
     *
     * @return array{disabled:int,restored:int}
     */
    public static function enforcePlan(User $user): array
    {
        if ($user->isAdmin()) {
            return ['disabled' => 0, 'restored' => 0];
        }
        $limit = $user->planInfo()['sites'];
        $disabled = 0;
        $restored = 0;
        $clients = static::where('created_by', $user->id)->orderBy('id')->get();
        $slots = $limit;
        foreach ($clients as $c) {
            $wanted = $c->enabled || $c->plan_locked; // yang dimatikan manual tetap mati
            if ($wanted && $slots > 0) {
                $slots--;
                if (!$c->enabled) {
                    $c->forceFill(['enabled' => true, 'plan_locked' => false])->save();
                    $restored++;
                }
            } elseif ($c->enabled) {
                $c->forceFill(['enabled' => false, 'plan_locked' => true])->save();
                $disabled++;
            }
        }

        return ['disabled' => $disabled, 'restored' => $restored];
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
            'plan_locked' => $this->plan_locked,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'request_count' => $this->request_count,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
