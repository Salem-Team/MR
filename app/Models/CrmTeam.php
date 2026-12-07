<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CrmTeam extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'name', 'leader_id', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'crm_team_user');
    }
}
