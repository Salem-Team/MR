<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ErpBrainAuditRun extends Model
{
    protected $table = 'erp_brain_audit_runs';

    protected $fillable = [
        'type',
        'status',
        'checks_passed',
        'checks_failed',
        'issues_fixed',
        'results',
        'errors',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'results' => 'array',
        'errors' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];
}
