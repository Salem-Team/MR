<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Department extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'code',
        'description',
        'color',
        'icon',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        // الكود اختياري: لو فاضي يتولد (العمود فريد على الجدول كله، فيشمل المحذوف وباقي الشركات)
        static::creating(function (Department $department) {
            if (filled($department->code)) {
                return;
            }
            $n = (int) static::withoutGlobalScopes()->max('id');
            do {
                $code = 'DEP-'.str_pad((string) ++$n, 3, '0', STR_PAD_LEFT);
            } while (static::withoutGlobalScopes()->where('code', $code)->exists());
            $department->code = $code;
        });
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function kpis(): HasMany
    {
        return $this->hasMany(KPI::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
