<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DashboardUserWorkCounter extends Model
{
    protected $table = 'dashboard_user_work_counters';

    protected $fillable = [
        'user_id',
        'tenant_id',
        'projects_total',
        'projects_planning',
        'projects_in_progress',
        'projects_on_hold',
        'projects_completed',
        'projects_cancelled',
        'tasks_total',
        'tasks_todo',
        'tasks_in_progress',
        'tasks_review',
        'tasks_completed',
        'tasks_cancelled',
        'contracts_total',
        'contracts_draft',
        'contracts_active',
        'contracts_completed',
        'contracts_cancelled',
        'contracts_expired',
        'contracts_active_value_sum',
        'reconcile_version',
        'reconciled_at',
    ];

    protected function casts(): array
    {
        return [
            'contracts_active_value_sum' => 'decimal:2',
            'reconciled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
