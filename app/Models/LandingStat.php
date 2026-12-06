<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LandingStat extends Model
{
    protected $table = 'landing_stats';

    protected $fillable = [
        'icon',
        'value_prefix',
        'value_number',
        'value_suffix',
        'value_static',
        'title',
        'description',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'value_number' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    /** @return Builder<static> */
    public function scopeActiveOrdered(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }
}
