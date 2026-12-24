<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Precomputed per-day financial aggregates for CRM dashboard charts (tenant-wide).
 * Populated by {@see \App\Console\Commands\DashboardRebuildRollupsCommand} / scheduled job.
 */
class DashboardDailyRollup extends Model
{
    protected $table = 'dashboard_daily_rollups';

    /** The table has computed_at only. */
    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'client_id',
        'stat_date',
        'invoices_created_count',
        'invoices_created_total',
        'payments_completed_sum',
        'computed_at',
    ];

    protected function casts(): array
    {
        return [
            'stat_date' => 'date',
            'invoices_created_total' => 'decimal:4',
            'payments_completed_sum' => 'decimal:4',
            'computed_at' => 'datetime',
        ];
    }
}
