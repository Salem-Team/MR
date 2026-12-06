<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutonomousSystemRepairLog extends Model
{
    protected $table = 'autonomous_system_repair_logs';

    protected $fillable = [
        'action', 'target_type', 'target_id', 'description',
        'before', 'after', 'success', 'triggered_by_alert_id',
    ];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'success' => 'boolean',
    ];

    public function alert(): BelongsTo
    {
        return $this->belongsTo(AutonomousSystemAlert::class, 'triggered_by_alert_id');
    }
}
