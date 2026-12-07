<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu perangkat (atau klien tanpa cookie) dari satu IP di satu website. */
class SiteVisitor extends Model
{
    protected $fillable = ['api_client_id', 'ip_address', 'device_id', 'user_agent', 'requests', 'attacks', 'trusted', 'last_seen_at'];

    protected function casts(): array
    {
        return ['requests' => 'integer', 'attacks' => 'integer', 'trusted' => 'boolean', 'last_seen_at' => 'datetime'];
    }
}
