<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LandingFeatureItem extends Model
{
    protected $table = 'landing_feature_items';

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
     * @return list<array{icon: string, title: string, description: string|null, sort_order: int, is_active: bool}>
     */
    public static function defaultSeedRows(): array
    {
        return [
            [
                'icon' => 'tabler-award',
                'title' => 'خبرة عملية',
                'description' => 'فريق متخصص بخبرة سنوات في خدمة العملاء ونمو الأعمال.',
                'sort_order' => 0,
                'is_active' => true,
            ],
            [
                'icon' => 'tabler-chart-arrows',
                'title' => 'دقة عالية',
                'description' => 'نضمن جودة المخرجات والتقارير.',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'icon' => 'tabler-scale',
                'title' => 'التزام مهني',
                'description' => 'العمل وفق أفضل الممارسات والمعايير.',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'icon' => 'tabler-shield-lock',
                'title' => 'سرية البيانات',
                'description' => 'حماية كاملة لبيانات العملاء.',
                'sort_order' => 3,
                'is_active' => true,
            ],
        ];
    }
}
