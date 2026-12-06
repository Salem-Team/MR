<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DashboardSnapshot extends Model
{
    public $timestamps = false;

    protected $table = 'dashboard_snapshots';

    protected $fillable = [
        'tenant_id',
        'snapshot_hash',
        'payload',
        'computed_at',
        'dashboard_cache_version',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'computed_at' => 'datetime',
        ];
    }
}
