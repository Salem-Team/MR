<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KPIMeasurement extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'kpi_measurements';

    protected static function booted(): void
    {
        static::creating(function (KPIMeasurement $row) {
            if (empty($row->tenant_id) && $row->kpi_id) {
                $row->tenant_id = KPI::query()->whereKey($row->kpi_id)->value('tenant_id');
            }
        });
    }

    protected $fillable = [
        'tenant_id',
        'kpi_id',
        'kpi_period_id',
        'measured_value',
        'measured_at',
        'calculation_method',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'measured_value' => 'decimal:2',
        'measured_at' => 'date',
    ];

    /**
     * Get the KPI this measurement belongs to
     */
    public function kpi(): BelongsTo
    {
        return $this->belongsTo(KPI::class, 'kpi_id');
    }

    /**
     * Get the period this measurement belongs to
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(KPIPeriod::class, 'kpi_period_id');
    }

    /**
     * Get the user who created this measurement
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Scope for auto-calculated measurements
     */
    public function scopeAuto($query)
    {
        return $query->where('calculation_method', 'auto');
    }

    /**
     * Scope for manual measurements
     */
    public function scopeManual($query)
    {
        return $query->where('calculation_method', 'manual');
    }
}
