<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class AutonomousSystemConfig extends Model
{
    protected $table = 'autonomous_system_config';

    protected $fillable = ['key', 'value', 'meta'];

    protected $casts = ['meta' => 'array'];

    public static function getValue(string $key, $default = null)
    {
        $cacheKey = 'autonomous_system_config_'.$key;

        return Cache::remember($cacheKey, 300, function () use ($key, $default) {
            $row = static::where('key', $key)->first();

            return $row ? $row->value : $default;
        });
    }

    public static function setValue(string $key, ?string $value, ?array $meta = null): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'meta' => $meta]
        );
        Cache::forget('autonomous_system_config_'.$key);
    }
}
