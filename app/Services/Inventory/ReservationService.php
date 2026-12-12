<?php

namespace App\Services\Inventory;

use App\Models\ClientMaterial;
use App\Models\InventoryItem;
use App\Models\Warehouse;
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

    /** بعد نقص كمية صنف: الحجز الزائد عن الكمية الفعلية ينتقل لصنف مطابق أو يُسحب من الخامات. */
    public function trim(InventoryItem $item): void
    {
        $over = (int) $item->reserved_quantity - max(0, (int) $item->quantity);
        if ($over > 0) {
            $item->decrement('reserved_quantity', $over);
            $this->rehome($item->warehouse_id, $item->name, $item->unit, $over);
        }
    }

    /** $lost حجز فقد غطاءه: يُنقل لأصناف مطابقة، وما لا يغطيه المخزون يُسحب من أحدث الخامات أولاً. */
    public function rehome(?int $warehouseId, string $name, ?string $unit, int $lost): void
    {
        $tenantId = (int) Warehouse::withoutGlobalScopes()->whereKey($warehouseId)->value('tenant_id');
        $lost -= $this->reserve($name, $unit, $tenantId, $lost);
        if ($lost <= 0) {
            return;
        }
        foreach ($this->materialsHolding($tenantId, $name, $unit) as $m) {
            $cut = min($lost, (int) $m->reserved_qty);
            $this->hold($m, (int) $m->reserved_qty - $cut);
            if (($lost -= $cut) <= 0) {
                return;
            }
        }
    }

    /** خامات المستأجر الحاجزة لهذا الصنف، الأحدث أولاً. */
    public function materialsHolding(int $tenantId, string $name, ?string $unit): \Illuminate\Support\Collection
    {
        $key = fn (?string $n, ?string $u) => InventoryStockAvailability::normalize($n).'|'.InventoryStockAvailability::normalize($u);

        return ClientMaterial::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('reserved_qty', '>', 0)->orderByDesc('id')->get()
            ->filter(fn (ClientMaterial $m) => $key($m->name, $m->unit) === $key($name, $unit));
    }

    /** يضبط المحجوز للخامة ويشتق منه المتاح والحالة (بدون أحداث الحفظ كي لا يُعاد الحجز). */
    public function hold(ClientMaterial $m, int $reserved): void
    {
        $qty = min((float) $m->available_qty, (float) $reserved);
        $data = ['reserved_qty' => $reserved, 'available_qty' => $qty,
            'availability' => $qty <= 0 ? 'unavailable' : ($qty >= (float) $m->quantity ? 'available' : 'partial')];
        $m->newQuery()->withoutGlobalScopes()->whereKey($m->id)->update($data);
        $m->forceFill($data)->syncOriginal();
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
