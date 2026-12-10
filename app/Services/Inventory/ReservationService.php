<?php

namespace App\Services\Inventory;

use App\Models\ClientMaterial;
use App\Services\InventoryStockAvailability;

/** حجز المخزون لخامات العملاء المغطاة من المخزن: المتاح = quantity - reserved_quantity ولا ينزل عن صفر. */
class ReservationService
{
    public function __construct(private InventoryStockAvailability $stock) {}

    /** يحجز حتى $qty من الأصناف المطابقة ويرجع المحجوز فعلاً. */
    public function reserve(string $name, ?string $unit, int $tenantId, int $qty): int
    {
        $left = $qty;
        foreach ($this->stock->items($name, $unit, $tenantId) as $item) {
            $take = min($left, max(0, $item->quantity - $item->reserved_quantity));
            if ($take > 0) {
                $item->increment('reserved_quantity', $take);
                $left -= $take;
            }
        }

        return $qty - $left;
    }

    public function release(string $name, ?string $unit, int $tenantId, int $qty): void
    {
        $left = $qty;
        foreach ($this->stock->items($name, $unit, $tenantId) as $item) {
            $give = min($left, $item->reserved_quantity);
            if ($give > 0) {
                $item->decrement('reserved_quantity', $give);
                $left -= $give;
            }
        }
    }

    public function releaseMaterial(ClientMaterial $m): void
    {
        if ($m->reserved_qty > 0) {
            $this->release($m->name, $m->unit, (int) $m->tenant_id, (int) $m->reserved_qty);
            $m->newQuery()->whereKey($m->id)->update(['reserved_qty' => 0]);
            $m->reserved_qty = 0;
        }
    }

    /** يعيد حجز الخامة بما تغطيه من المخزن (لا يحجز لو الكمية يدوية والمخزون لا يعرف الصنف). */
    public function syncMaterial(ClientMaterial $m): void
    {
        $this->releaseMaterial($m);
        $got = (float) $m->available_qty > 0 ? $this->reserve($m->name, $m->unit, (int) $m->tenant_id, (int) ceil((float) $m->available_qty)) : 0;
        $m->newQuery()->whereKey($m->id)->update(['reserved_qty' => $got]);
        $m->reserved_qty = $got;
    }
}
