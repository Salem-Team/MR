<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BlogSectionSetting extends Model
{
    protected $fillable = [
        'is_visible',
        'section_label',
        'section_description',
    ];

    protected $casts = [
        'is_visible' => 'boolean',
    ];

    /** Return the single settings row, creating it if absent. */
    public static function instance(): static
    {
        return static::firstOrCreate(
            ['id' => 1],
            [
                'is_visible'          => true,
                'section_label'       => 'المقالات',
                'section_description' => null,
            ]
        );
    }
}
