<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Services\Kpi\KpiCalculationService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class KPI extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $table = 'kpis';

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'department_id',
        'calculation_type',
        'calculation_rule',
        'target_value',
        'unit',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'calculation_rule' => 'array',
        'target_value' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function periods(): HasMany
    {
        return $this->hasMany(KPIPeriod::class, 'kpi_id')->orderBy('order');
    }

    public function measurements(): HasMany
    {
        return $this->hasMany(KPIMeasurement::class, 'kpi_id')->orderBy('measured_at', 'desc');
    }

    public function kpiTasks(): HasMany
    {
        return $this->hasMany(KPITask::class, 'kpi_id');
    }

    public function calculateDynamicValue($startDate = null, $endDate = null): float
    {
        return app(KpiCalculationService::class)->calculate($this, $startDate, $endDate);
    }

    public function getCurrentValue($periodId = null): float
    {
        if ($this->calculation_type === 'dynamic') {
            $period = $periodId ? $this->periods()->find($periodId) : null;
            $startDate = $period ? $period->start_date : null;
            $endDate = $period ? $period->end_date : null;

            if ($period === null && $this->dynamicDefaultsToCurrentMonth()) {
                $startDate = now()->startOfMonth();
                $endDate = now()->endOfMonth();
            }

            return $this->calculateDynamicValue($startDate, $endDate);
        }

        $measurement = $this->measurements()
            ->when($periodId, function ($q) use ($periodId) {
                $q->where('kpi_period_id', $periodId);
            })
            ->latest('measured_at')
            ->first();

        return $measurement ? (float) $measurement->measured_value : 0.0;
    }

    /**
     * Normalized ratio for progress UI and status thresholds (supports lower-is-better KPIs).
     */
    public function getAchievementRatioPercent($periodId = null): float
    {
        $currentValue = $this->getCurrentValue($periodId);
        $targetValue = $periodId
            ? (float) ($this->periods()->find($periodId)?->target_value ?? $this->target_value)
            : (float) $this->target_value;

        return round(app(KpiCalculationService::class)->performanceRatio($currentValue, $targetValue, $this), 2);
    }

    public function getPerformanceStatus($periodId = null): string
    {
        $ratio = $this->getAchievementRatioPercent($periodId);

        return app(KpiCalculationService::class)->performanceStatusFromRatio($ratio);
    }

    /**
     * Single pass for list/dashboard rows: optional calendar window overrides default dynamic month / manual latest.
     *
     * @return array{current_value: float, performance_status: string, achievement_percent: float}
     */
    public function computeDashboardRow(?string $rangeStart = null, ?string $rangeEnd = null): array
    {
        $start = $rangeStart ? Carbon::parse($rangeStart)->startOfDay() : null;
        $end = $rangeEnd ? Carbon::parse($rangeEnd)->endOfDay() : null;
        $hasWindow = $start !== null && $end !== null;

        if ($this->calculation_type === 'dynamic') {
            $current = $hasWindow
                ? $this->calculateDynamicValue($start, $end)
                : $this->getCurrentValue();
        } elseif ($hasWindow) {
            $measurement = $this->measurements()
                ->whereBetween('measured_at', [$start->toDateString(), $end->toDateString()])
                ->latest('measured_at')
                ->first();
            $current = $measurement ? (float) $measurement->measured_value : 0.0;
        } else {
            $current = $this->getCurrentValue();
        }

        $target = (float) $this->target_value;
        $svc = app(KpiCalculationService::class);
        $ratio = round($svc->performanceRatio($current, $target, $this), 2);

        return [
            'current_value' => $current,
            'performance_status' => $svc->performanceStatusFromRatio($ratio),
            'achievement_percent' => $ratio,
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeDynamic($query)
    {
        return $query->where('calculation_type', 'dynamic');
    }

    public function scopeManual($query)
    {
        return $query->where('calculation_type', 'manual');
    }

    /**
     * HR/finance/delayed KPIs need a calendar window; default headline to current month when no KPI period is selected.
     */
    public function dynamicDefaultsToCurrentMonth(): bool
    {
        $t = is_array($this->calculation_rule) ? ($this->calculation_rule['type'] ?? '') : '';

        return in_array($t, [
            'hr_attendance_rate',
            'hr_employee_performance_avg',
            'finance_invoice_total',
            'finance_expense_total',
            'finance_net_profit',
            'project_avg_progress',
            'project_completion_rate',
            'project_delayed_count',
        ], true);
    }
}
