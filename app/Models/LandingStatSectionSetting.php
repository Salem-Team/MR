<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LandingStatSectionSetting extends Model
{
    protected $table = 'landing_stat_section_settings';

    protected $fillable = [
        'is_visible',
        'eyebrow',
        'heading',
        'subheading',
        'trust_bar_items',
    ];

    protected $casts = [
        'is_visible' => 'boolean',
        'trust_bar_items' => 'array',
    ];

    public static function instance(): static
    {
        $defaultTrust = [
            ['icon' => 'tabler-shield-check', 'text' => 'عضو في نقابة المحاسبين والمراجعين'],
            ['icon' => 'tabler-certificate', 'text' => 'معتمدون لدى هيئة الضرائب المصرية'],
            ['icon' => 'tabler-lock', 'text' => 'سرية تامة لبيانات العملاء'],
        ];

        return static::firstOrCreate(
            ['id' => 1],
            [
                'is_visible' => true,
                'eyebrow' => 'إنجازاتنا بالأرقام',
                'heading' => 'أرقامنا تتحدث',
                'subheading' => 'ثقة مبنية على سنوات من الإنجازات الحقيقية مع عملائنا',
                'trust_bar_items' => $defaultTrust,
            ]
        );
    }
}
