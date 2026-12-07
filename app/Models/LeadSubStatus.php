<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class LeadSubStatus extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'lead_status_id', 'name'];

    /** قاعدة تحقق: الحالة الفرعية تتبع المرحلة المختارة. */
    public static function belongsToStageRule(?int $stageId): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($stageId) {
            if ($value !== null && ! static::query()->whereKey($value)->where('lead_status_id', $stageId)->exists()) {
                $fail('الحالة الفرعية لا تتبع المرحلة المختارة');
            }
        };
    }
}
