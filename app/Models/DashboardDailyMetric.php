<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DashboardDailyMetric extends Model
{
    protected $table = 'dashboard_daily_metrics';

    protected $fillable = [
        'tenant_id',
        'stat_date',
        'tasks_completed_count',
        'invoices_created_count',
        'invoices_total',
        'payments_total',
        'revenue_sum',
    ];

    protected function casts(): array
    {
        return [
            'stat_date' => 'date',
            'invoices_total' => 'decimal:4',
            'payments_total' => 'decimal:4',
            'revenue_sum' => 'decimal:4',
        ];
    }
}
