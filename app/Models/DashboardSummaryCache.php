<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DashboardSummaryCache extends Model
{
    protected $table = 'dashboard_summary_cache';

    protected $fillable = [
        'tenant_id',
        'cache_key',
        'payload',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}
