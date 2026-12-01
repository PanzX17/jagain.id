<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jejak aksi admin. IP selalu dari request()->ip(), tidak pernah dari input pengguna.
 */
class AuditLog extends Model
{
    protected $fillable = ['user_id', 'action', 'subject', 'meta', 'ip_address'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public static function record(?int $userId, string $action, ?string $subject = null, array $meta = [], ?string $ip = null): self
    {
        return static::create([
            'user_id' => $userId,
            'action' => $action,
            'subject' => $subject !== null ? mb_substr($subject, 0, 255) : null,
            'meta' => $meta,
            'ip_address' => $ip,
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
