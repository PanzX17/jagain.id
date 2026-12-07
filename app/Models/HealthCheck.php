<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HealthCheck extends Model
{
    public $timestamps = false;

    protected $fillable = ['api_client_id', 'up', 'status_code', 'response_ms', 'checked_at'];

    protected function casts(): array
    {
        return ['up' => 'boolean', 'status_code' => 'integer', 'response_ms' => 'integer', 'checked_at' => 'datetime'];
    }
}
