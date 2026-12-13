<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientMaterial extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'client_id', 'name', 'spec', 'quantity', 'unit', 'availability', 'available_qty', 'reserved_qty', 'supply_order_id', 'note', 'warehouse_id', 'ordered_qty'];

    protected $casts = ['quantity' => 'decimal:2', 'available_qty' => 'decimal:2', 'ordered_qty' => 'decimal:2'];

    protected static function booted(): void
    {
        $rs = fn () => app(\App\Services\Inventory\ReservationService::class);
        // تعديل الكمية قبل الاستلام يعيد حساب المطلوب توريده.
        static::saving(function (self $m) {
            if ($m->supply_order_id && $m->isDirty(['quantity', 'supply_order_id'])
                && in_array($m->supplyOrder()->withoutGlobalScopes()->value('status'), ['requested', 'ordered'], true)) {
                $m->ordered_qty = max(0, $m->missingQty());
            }
        });
        static::saved(fn (self $m) => $rs()->syncMaterial($m));
        static::deleted(fn (self $m) => $rs()->releaseMaterial($m));
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function supplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class);
    }

    public function missingQty(): float
    {
        return (float) $this->quantity - (float) $this->available_qty;
    }

    /** كمية أمر التوريد؛ الأوامر الأقدم من العمود ordered_qty تأخذ الناقص الحالي. */
    public function orderQty(): float
    {
        return (float) ($this->ordered_qty ?? ($this->missingQty() ?: $this->quantity));
    }
}
