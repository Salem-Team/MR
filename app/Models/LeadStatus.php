<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeadStatus extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = ['tenant_id', 'key', 'name', 'name_en', 'color', 'sort_order', 'is_default', 'is_active',
        'pipeline_id', 'probability', 'expected_days'];

    protected $casts = ['is_default' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer',
        'probability' => 'integer', 'expected_days' => 'integer'];

    /** مفاتيح يعتمد عليها منطق النظام فلا تُحذف. */
    public const SYSTEM_KEYS = ['lost', 'done'];

    protected static function booted(): void
    {
        static::creating(function (LeadStatus $status) {
            $status->pipeline_id ??= LeadPipeline::defaultFor($status->tenant_id)->id;
        });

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

    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(LeadPipeline::class, 'pipeline_id');
    }

    public function subStatuses(): HasMany
    {
        return $this->hasMany(LeadSubStatus::class)->orderBy('id');
    }

    /** مراحل المسار الافتراضي أولًا؛ label يحمل اسم المسار لمراحل المسارات الأخرى. */
    public static function ordered(?Builder $query = null): Collection
    {
        $other = fn (LeadStatus $s) => $s->pipeline && ! $s->pipeline->is_default;

        return ($query ?? static::query())->with('pipeline')->orderBy('sort_order')->orderBy('id')->get()
            ->sortBy(fn (LeadStatus $s) => $other($s) ? $s->pipeline_id : 0)->values()
            ->each(fn (LeadStatus $s) => $s->setAttribute('label', $other($s) ? "{$s->name} ({$s->pipeline->name})" : $s->name));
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
