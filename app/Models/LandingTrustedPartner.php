<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class LandingTrustedPartner extends Model
{
    protected $table = 'landing_trusted_partners';

    protected $fillable = [
        'name',
        'show_name',
        'icon',
        'logo_path',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'show_name' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function getLogoUrlAttribute(): ?string
    {
        if (! is_string($this->logo_path) || $this->logo_path === '') {
            return null;
        }

        // القرص الافتراضي هو local (‎storage/app/private‎)؛ الشعار مرفوع على قرص public،
        // فتحديد القرص صريحاً يمنع توليد رابط لا يقابله ملف.
        return Storage::disk('public')->url($this->logo_path);
    }
}
