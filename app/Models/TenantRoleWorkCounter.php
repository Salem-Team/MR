<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Reserved for future role-sharded aggregates (e.g. manager vs employee).
 */
class TenantRoleWorkCounter extends Model
{
    protected $table = 'tenant_role_work_counters';

    protected $fillable = [
        'tenant_id',
        'role_key',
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
    ];

    protected function casts(): array
    {
        return [
            'contracts_active_value_sum' => 'decimal:2',
        ];
    }
}
