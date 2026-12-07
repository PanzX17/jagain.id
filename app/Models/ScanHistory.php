<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScanHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'ip_address',
        'device_id',
        'endpoint',
        'method',
        'payload',
        'attack_type',
        'prediction',
        'confidence',
        'action',
        'engine',
        'source',
        'user_id',
        'api_client_id',
    ];

    protected function casts(): array
    {
        return [
            'prediction' => 'integer',
            'confidence' => 'float',
        ];
    }

    /**
     * Setiap akun hanya melihat log miliknya, admin juga. Log tanpa pemilik (kunci global
     * WAF_API_KEY, data contoh) milik operator, jadi ikut terlihat oleh admin.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $w) use ($user) {
            $w->where('user_id', $user->id)
                ->orWhereIn('api_client_id', ApiClient::ownedBy($user)->select('id'));
            if ($user->isAdmin()) {
                $w->orWhere(fn (Builder $o) => $o->whereNull('user_id')->whereNull('api_client_id'));
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function apiClient(): BelongsTo
    {
        return $this->belongsTo(ApiClient::class);
    }

    public function toLogArray(): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->created_at?->toIso8601String(),
            'ip_address' => $this->ip_address,
            'device_id' => $this->device_id,
            'endpoint' => $this->endpoint,
            'method' => $this->method,
            'payload' => $this->payload,
            'attack_type' => $this->attack_type,
            'prediction' => $this->prediction,
            'confidence' => $this->confidence,
            'action' => $this->action,
            'engine' => $this->engine,
            'source' => $this->source,
            'user' => $this->user?->name,
            'site' => $this->apiClient?->name,
        ];
    }
}
