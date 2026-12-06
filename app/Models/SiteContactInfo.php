<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteContactInfo extends Model
{
    protected $fillable = [
        'type',
        'label',
        'slug',
        'locality',
        'governorate',
        'telephone',
        'value',
        'value_extra',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public const TYPE_EMAIL = 'email';

    public const TYPE_PHONE_MOBILE = 'phone_mobile';

    public const TYPE_PHONE_LANDLINE = 'phone_landline';

    public const TYPE_BRANCH = 'branch';

    public static function types(): array
    {
        return [
            self::TYPE_EMAIL => 'البريد الإلكتروني',
            self::TYPE_PHONE_MOBILE => 'موبايل',
            self::TYPE_PHONE_LANDLINE => 'أرضي',
            self::TYPE_BRANCH => 'فرع / عنوان',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeBranches($query)
    {
        return $query->where('type', self::TYPE_BRANCH);
    }
}
