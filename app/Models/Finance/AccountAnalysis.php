<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class AccountAnalysis extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'account_id', 'parent_id', 'name'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** التحليل المختار يجب أن يتبع الحساب المختار. */
    public static function ruleFor(mixed $accountId): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($accountId) {
            if (! static::whereKey($value)->where('account_id', (int) $accountId)->exists()) {
                $fail('التحليل المختار لا يتبع الحساب');
            }
        };
    }

    /** الاسم كما يظهر في القيد: «العام › الخاص». */
    public function getLabelAttribute(): string
    {
        return $this->parent ? $this->parent->name.' › '.$this->name : $this->name;
    }

    /** خيارات سطور القيد، كل خاص تحت عامّه. */
    public static function options(): Collection
    {
        return static::with('parent')->get()
            ->map(fn (self $a) => ['id' => $a->id, 'account_id' => $a->account_id, 'label' => $a->label])
            ->sortBy('label')->values();
    }
}
