<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PenaltyType extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'name', 'default_deduction', 'is_active'];

    protected $casts = ['default_deduction' => 'float', 'is_active' => 'boolean'];

    public function penalties(): HasMany
    {
        return $this->hasMany(Penalty::class);
    }
}
