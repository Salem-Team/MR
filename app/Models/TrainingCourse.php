<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TrainingCourse extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const STATUSES = ['open', 'closed'];

    protected $fillable = ['tenant_id', 'title', 'provider', 'description', 'starts_on', 'ends_on', 'cost_per_person', 'status'];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'cost_per_person' => 'float'];

    public function nominations(): HasMany
    {
        return $this->hasMany(TrainingNomination::class);
    }
}
