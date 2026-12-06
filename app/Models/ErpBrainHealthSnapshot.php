<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ErpBrainHealthSnapshot extends Model
{
    protected $table = 'erp_brain_health_snapshots';

    protected $fillable = [
        'status',
        'api_requests_1h',
        'api_errors_1h',
        'slow_queries_1h',
        'avg_response_ms',
        'db_connection_time_ms',
        'checks',
        'meta',
        'measured_at',
    ];

    protected $casts = [
        'checks' => 'array',
        'meta' => 'array',
        'measured_at' => 'datetime',
        'avg_response_ms' => 'float',
        'db_connection_time_ms' => 'float',
    ];
}
