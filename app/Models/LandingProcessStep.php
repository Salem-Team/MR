<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LandingProcessStep extends Model
{
    protected $table = 'landing_process_steps';

    protected $fillable = [
        'icon',
        'title',
        'description',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /** @return Builder<static> */
    public function scopeActiveOrdered(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return list<array{icon: string, title: string, description: string, sort_order: int, is_active: bool}>
     */
    public static function defaultSeedRows(): array
    {
        return [
            [
                'icon' => 'tabler-message-2',
                'title' => 'استشارة أولية',
                'description' => 'نستمع لاحتياجاتك ونحدد نطاق الخدمة والجدول الزمني المناسب',
                'sort_order' => 0,
                'is_active' => true,
            ],
            [
                'icon' => 'tabler-chart-histogram',
                'title' => 'تحليل وتنظيم',
                'description' => 'مراجعة المتطلبات وتنظيم العمل وفق خطة واضحة',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'icon' => 'tabler-file-invoice',
                'title' => 'تنفيذ وتوثيق',
                'description' => 'تنفيذ المهام مع توثيق شفاف للمخرجات',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'icon' => 'tabler-clipboard-check',
                'title' => 'مراجعة ومتابعة',
                'description' => 'مراجعة النتائج وتقديم التوصيات مع متابعة مستمرة',
                'sort_order' => 3,
                'is_active' => true,
            ],
        ];
    }
}
