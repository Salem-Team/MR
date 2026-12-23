<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SystemSetting extends Model
{
    protected $fillable = [
        'reset_file_numbering_per_branch',
        'auto_create_project_from_contract',
    ];

    protected $casts = [
        'reset_file_numbering_per_branch' => 'boolean',
        'auto_create_project_from_contract' => 'boolean',
    ];

    private const CACHE_KEY = 'system_settings.singleton';

    /** Return the single settings row, creating it if absent. */
    public static function instance(): static
    {
        if (! Schema::hasTable('system_settings')) {
            return new static([
                'id' => 1,
                'reset_file_numbering_per_branch' => false,
            ]);
        }

        return static::firstOrCreate(
            ['id' => 1],
            ['reset_file_numbering_per_branch' => false]
        );
    }

    /**
     * هل يُعاد ترقيم الملفات من الصفر لكل فرع؟
     * الافتراضي false = استمرار الترقيم عبر الفروع.
     */
    public static function resetFileNumberingPerBranch(): bool
    {
        if (! Schema::hasTable('system_settings')) {
            return false;
        }

        // Store 0/1 (not bool) so Redis/string drivers never confuse a cache miss with false.
        // Cast via (int)===1 — (bool)"0" is false in PHP, but keep the check explicit.
        return ((int) Cache::remember(self::CACHE_KEY, 60, function () {
            return static::instance()->reset_file_numbering_per_branch ? 1 : 0;
        })) === 1;
    }

    /** فتح المشروع تلقائياً عند تفعيل عقد تنفيذ — الافتراضي false. */
    public static function autoCreateProjectFromContract(): bool
    {
        return Schema::hasTable('system_settings')
            && (bool) static::instance()->auto_create_project_from_contract;
    }

    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::forgetCache());
        static::deleted(fn () => static::forgetCache());
    }
}
