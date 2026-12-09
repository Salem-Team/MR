<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplyOrder extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'client_id', 'number', 'status', 'requested_by', 'requested_at', 'received_at'];

    protected $casts = ['requested_at' => 'datetime', 'received_at' => 'datetime'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(ClientMaterial::class);
    }
}
