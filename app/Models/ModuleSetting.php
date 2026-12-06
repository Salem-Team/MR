<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class ModuleSetting extends Model
{
    protected $fillable = ['key', 'value'];

    protected $casts = ['value' => 'json'];

    private const CACHE_KEY = 'module_settings.all';

    /** Stored value, else the registry default (config/module_settings.php), else $default. */
    public static function get(string $key, mixed $default = null): mixed
    {
        $all = static::all_();
        if (array_key_exists($key, $all)) {
            return $all[$key];
        }

        return static::registryDefault($key, $default);
    }

    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, mixed> */
    private static function all_(): array
    {
        if (! Schema::hasTable('module_settings')) {
            return [];
        }

        return Cache::remember(self::CACHE_KEY, 60, fn () => static::query()->pluck('value', 'key')->all());
    }

    private static function registryDefault(string $key, mixed $fallback): mixed
    {
        foreach (config('module_settings', []) as $module) {
            foreach ($module['fields'] as $field) {
                if ($field['key'] === $key) {
                    return $field['default'];
                }
            }
        }

        return $fallback;
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::forgetCache());
        static::deleted(fn () => static::forgetCache());
    }
}
