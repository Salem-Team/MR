<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollSchema extends Model
{
    use BelongsToTenant;

    protected $table = 'payroll_schema';

    protected $fillable = [
        'tenant_id',
        'name',
        'name_ar',
        'is_default',
        'late_deduction_type',
        'late_deduction_value',
        'late_grace_minutes',
        'late_strict_mode',
        'transport_allowance_default',
        'misconduct_deduction_default',
        'leave_deduction_daily_ratio',
        'bonus_default',
        'incentive_items',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'late_deduction_value' => 'decimal:2',
        'late_grace_minutes' => 'integer',
        'late_strict_mode' => 'boolean',
        'transport_allowance_default' => 'decimal:2',
        'misconduct_deduction_default' => 'decimal:2',
        'leave_deduction_daily_ratio' => 'decimal:4',
        'bonus_default' => 'decimal:2',
        'incentive_items' => 'array',
    ];

    /**
     * القالب الافتراضي للعميل الحالي (مرتب واحد نشط لكل مستأجر).
     */
    public static function defaultTemplate(): ?self
    {
        return static::query()->where('is_default', true)->orderBy('id')->first()
            ?? static::query()->orderBy('id')->first();
    }

    /**
     * @deprecated استخدم defaultTemplate()
     */
    public static function active(): ?self
    {
        return static::defaultTemplate();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'payroll_schema_id');
    }
}
