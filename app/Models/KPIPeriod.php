<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Services\Kpi\KpiCalculationService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KPIPeriod extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'kpi_periods';

    protected static function booted(): void
    {
        static::creating(function (KPIPeriod $period) {
            if (empty($period->tenant_id) && $period->kpi_id) {
                $period->tenant_id = KPI::query()->whereKey($period->kpi_id)->value('tenant_id');
            }
        });
    }

    protected $fillable = [
        'tenant_id',
        'kpi_id',
        'name',
        'period_type',
        'start_date',
        'end_date',
        'target_value',
        'order',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'target_value' => 'decimal:2',
        'order' => 'integer',
    ];

    /**
     * Get the KPI this period belongs to
     */
    public function kpi(): BelongsTo
    {
        return $this->belongsTo(KPI::class, 'kpi_id');
    }

    /**
     * Get all measurements for this period
     */
    public function measurements(): HasMany
    {
        return $this->hasMany(KPIMeasurement::class, 'kpi_period_id')->orderBy('measured_at', 'desc');
    }

    /**
     * Get current measurement value for this period
     */
    public function getCurrentValue(): float
    {
        $latestMeasurement = $this->measurements()->latest('measured_at')->first();

        if ($latestMeasurement) {
            return (float) $latestMeasurement->measured_value;
        }

        // If no measurement, calculate dynamically if KPI is dynamic
        if ($this->kpi->calculation_type === 'dynamic') {
            return $this->kpi->calculateDynamicValue($this->start_date, $this->end_date);
        }

        return 0;
    }

    /**
     * Get performance percentage
     */
    public function getPerformancePercentage(): float
    {
        $currentValue = $this->getCurrentValue();
        if ((float) $this->target_value == 0.0) {
            return 0.0;
        }

        return round(
            app(KpiCalculationService::class)->performanceRatio($currentValue, (float) $this->target_value, $this->kpi),
            2
        );
    }

    /**
     * Get performance status
     */
    public function getPerformanceStatus(): string
    {
        return app(KpiCalculationService::class)->performanceStatusFromRatio($this->getPerformancePercentage());
    }

    /**
     * Scope for periods in date range
     */
    public function scopeInDateRange($query, $startDate, $endDate)
    {
        return $query->where(function ($q) use ($startDate, $endDate) {
            $q->whereBetween('start_date', [$startDate, $endDate])
                ->orWhereBetween('end_date', [$startDate, $endDate])
                ->orWhere(function ($q2) use ($startDate, $endDate) {
                    $q2->where('start_date', '<=', $startDate)
                        ->where('end_date', '>=', $endDate);
                });
        });
    }
}
