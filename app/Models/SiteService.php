<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SiteService extends Model
{
    protected $fillable = [
        'title',
        'slug',
        'description',
        'meta_title',
        'meta_description',
        'icon',
        'category',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /** @var array<string, string> عناوين عربية شائعة → slug لاتيني ثابت للروابط العامة */
    public const TITLE_TO_SLUG = [
        'إدارة العمليات' => 'operations',
        'الاستشارات' => 'consulting',
        'التقارير والتحليل' => 'reporting',
        'دعم العملاء' => 'customer-support',
        // Legacy titles kept for existing tenant rows
        'إعداد القوائم المالية' => 'financial-statements',
        'مراجعة الحسابات' => 'audit',
        'الإقرارات الضريبية' => 'tax-returns',
        'الاستشارات المالية' => 'financial-advisory',
        'تأسيس الشركات' => 'company-incorporation',
        'إدارة الحسابات' => 'accounting-management',
    ];

    protected static function booted(): void
    {
        static::saving(function (SiteService $model) {
            $slugEmpty = trim((string) $model->slug) === '';
            if ($slugEmpty || $model->isDirty('slug') || ($model->isDirty('title') && $slugEmpty)) {
                $model->slug = static::ensureUniqueSlug($model->slug, $model->title, $model->getKey());
            }
        });
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Latin URL slug; Arabic titles yield empty Str::slug — fall back to service-{id} after save or generic base.
     */
    public static function ensureUniqueSlug(?string $slug, ?string $title, ?int $exceptId): string
    {
        $base = trim((string) $slug);
        $title = trim((string) $title);
        if ($base === '' && $title !== '' && isset(self::TITLE_TO_SLUG[$title])) {
            $base = self::TITLE_TO_SLUG[$title];
        }
        if ($base === '' && $title !== '') {
            $base = Str::slug($title);
        }
        if ($base === '') {
            $base = $exceptId ? 'service-'.$exceptId : 'service';
        }
        $base = Str::limit($base, 100, '');
        $candidate = $base;
        $n = 2;
        while (static::query()
            ->where('slug', $candidate)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->exists()) {
            $candidate = Str::limit($base.'-'.$n, 120, '');
            $n++;
        }

        return $candidate;
    }
}
