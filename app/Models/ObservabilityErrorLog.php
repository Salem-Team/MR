<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ObservabilityErrorLog extends Model
{
    protected $table = 'observability_error_logs';

    protected $fillable = [
        'error_type',
        'severity',
        'message',
        'stack_trace',
        'user_id',
        'route',
        'method',
        'request_data',
        'ip_address',
        'user_agent',
        'resolved',
        'resolved_at',
        'resolved_by',
    ];

    protected $casts = [
        'request_data' => 'array',
        'resolved' => 'boolean',
        'resolved_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resolvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
