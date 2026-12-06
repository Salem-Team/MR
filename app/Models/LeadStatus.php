<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeadStatus extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = ['tenant_id', 'key', 'name', 'color', 'sort_order', 'is_default', 'is_active'];

    protected $casts = ['is_default' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];

    protected static function booted(): void
    {
        // حالة افتراضية واحدة فقط لكل مستأجر
        static::saved(function (LeadStatus $status) {
            if ($status->is_default) {
                static::withoutGlobalScopes()->where('tenant_id', $status->tenant_id)
                    ->where('id', '!=', $status->id)->update(['is_default' => false]);
            }
        });
    }

    /** سبب الخسارة مطلوب عند تفعيل الإعداد وكانت المرحلة الناتجة «خسارة». */
    public static function requiresLossReason(?int $statusId): bool
    {
        return $statusId && ModuleSetting::get('crm.require_loss_reason')
            && static::query()->whereKey($statusId)->where('key', 'lost')->exists();
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /** قاعدة تحقق: المرحلة موجودة ومفعلة (أو هي المرحلة الحالية للعميل دون تغيير). */
    public static function activeRule(?int $currentId = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($currentId) {
            if ($value === null || (int) $value === $currentId) {
                return;
            }
            if (! static::query()->whereKey($value)->where('is_active', true)->exists()) {
                $fail('مرحلة المتابعة غير موجودة أو غير مفعلة');
            }
        };
    }

}
