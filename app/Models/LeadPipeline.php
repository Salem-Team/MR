<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeadPipeline extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'name', 'is_default'];

    protected $casts = ['is_default' => 'boolean'];

    public function stages(): HasMany
    {
        return $this->hasMany(LeadStatus::class, 'pipeline_id');
    }

    /** المسار الافتراضي للمستأجر؛ يُنشأ لمستأجر أضيف بعد الترحيل. */
    public static function defaultFor(?int $tenantId): self
    {
        return static::withoutGlobalScopes()->firstOrCreate(['tenant_id' => $tenantId, 'is_default' => true], ['name' => 'مبيعات']);
    }
}
