<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientMaterial extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'client_id', 'name', 'spec', 'quantity', 'unit', 'availability', 'available_qty', 'reserved_qty', 'supply_order_id', 'note'];

    protected $casts = ['quantity' => 'decimal:2', 'available_qty' => 'decimal:2'];

    protected static function booted(): void
    {
        $rs = fn () => app(\App\Services\Inventory\ReservationService::class);
        static::saved(fn (self $m) => $rs()->syncMaterial($m));
        static::deleted(fn (self $m) => $rs()->releaseMaterial($m));
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function supplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class);
    }

    public function missingQty(): float
    {
        return (float) $this->quantity - (float) $this->available_qty;
    }
}
