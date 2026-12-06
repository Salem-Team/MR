<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Branding\BrandingService;
use Illuminate\Database\Eloquent\Model;

class PlatformBrand extends Model
{
    protected $table = 'platform_brands';

    protected $fillable = [
        'is_default',
        'display_name',
        'display_name_ar',
        'short_name',
        'logo_light',
        'logo_dark',
        'favicon',
        'colors',
        'website_title',
        'website_description',
        'export_prefix',
        'mobile_app_name',
        'domain',
    ];

    protected static function booted(): void
    {
        $bustBranding = static function (): void {
            if (app()->bound(BrandingService::class)) {
                app(BrandingService::class)->bustCache();
            }
        };

        static::saved($bustBranding);
        static::deleted($bustBranding);
    }

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'colors' => 'array',
        ];
    }
}
