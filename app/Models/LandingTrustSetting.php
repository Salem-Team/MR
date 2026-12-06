<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LandingTrustSetting extends Model
{
    protected $table = 'landing_trust_settings';

    protected $fillable = [
        'heading',
    ];

    public static function current(): self
    {
        $row = static::query()->orderBy('id')->first();
        if ($row !== null) {
            return $row;
        }

        return static::create([
            'heading' => 'يثق بنا شركات ومؤسسات رائدة',
        ]);
    }
}
