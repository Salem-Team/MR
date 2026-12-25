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

    /** يحجز حتى $qty من الأصناف المطابقة (في مخزن بعينه إن حُدد) ويرجع المحجوز فعلاً. */
    public function reserve(string $name, ?string $unit, int $tenantId, int $qty, ?int $warehouseId = null): int
    {
        $left = $qty;
        foreach ($this->stock->items($name, $unit, $tenantId, $warehouseId) as $item) {
            $take = min($left, max(0, $item->quantity - $item->reserved_quantity));
            if ($take > 0) {
                $item->increment('reserved_quantity', $take);
                $left -= $take;
            }
        }

        return $qty - $left;
    }

    public function release(string $name, ?string $unit, int $tenantId, int $qty, ?int $warehouseId = null): void
    {
        $left = $qty;
        // فك حجز خامة بلا مخزن لا يأخذ من حصة الخامات المرتبطة بمخزن بعينه.
        $keep = $warehouseId ? [] : $this->materialsHolding($tenantId, $name, $unit)->whereNotNull('warehouse_id')
            ->groupBy('warehouse_id')->map(fn ($g) => (int) $g->sum('reserved_qty'))->all();
        foreach ($this->stock->items($name, $unit, $tenantId, $warehouseId) as $item) {
            $kept = min((int) $item->reserved_quantity, $keep[$item->warehouse_id] ?? 0);
            if ($kept > 0) {
                $keep[$item->warehouse_id] -= $kept;
            }
            $give = min($left, $item->reserved_quantity - $kept);
            if ($give > 0) {
                $item->decrement('reserved_quantity', $give);
                $left -= $give;
            }
        }
    }

    public function releaseMaterial(ClientMaterial $m): void
    {
        if ($m->reserved_qty > 0) {
            // المخزن الأصلي: عند الحفظ قد يكون المخزن تغيّر.
            $this->release($m->name, $m->unit, (int) $m->tenant_id, (int) $m->reserved_qty, $m->getOriginal('warehouse_id'));
            $m->newQuery()->whereKey($m->id)->update(['reserved_qty' => 0]);
            $m->reserved_qty = 0;
        }
    }

    /** صرف للعميل: يستهلك حجزه (خامات مخزن الصرف أولاً) ويرجع المستهلك. المتاح والحالة كما هما لأن الخامة وصلت. */
    public function consume(InventoryItem $item, int $tenantId, int $clientId, int $qty): int
    {
        $left = $qty;
        $mine = $this->materialsHolding($tenantId, $item->name, $item->unit)->where('client_id', $clientId)
            ->sortBy(fn (ClientMaterial $m) => $m->warehouse_id == $item->warehouse_id ? 0 : ($m->warehouse_id ? 2 : 1));
        foreach ($mine as $m) {
            if (($take = min($left, (int) $m->reserved_qty)) <= 0) {
                continue;
            }
            $data = ['reserved_qty' => (int) $m->reserved_qty - $take, 'delivered_qty' => (int) $m->delivered_qty + $take];
            $m->newQuery()->withoutGlobalScopes()->whereKey($m->id)->update($data);
            $m->forceFill($data)->syncOriginal();
            $here = $m->warehouse_id && $m->warehouse_id != $item->warehouse_id ? 0 : min($take, (int) $item->reserved_quantity);
            if ($here > 0) {
                $item->decrement('reserved_quantity', $here);
            }
            if ($take > $here) {
                $this->release($item->name, $item->unit, $tenantId, $take - $here, $m->warehouse_id);
            }
            $left -= $take;
        }
        $item->refresh();

        return $qty - $left;
    }

    /** عكس صرف: المسلَّم يرجع حجزاً (بعد عودة الكمية للمخزن). */
    public function restore(InventoryItem $item, int $tenantId, int $clientId, int $qty): void
    {
        $key = fn ($m) => InventoryStockAvailability::normalize($m->name).'|'.InventoryStockAvailability::normalize($m->unit);
        $mine = ClientMaterial::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('client_id', $clientId)
            ->where('delivered_qty', '>', 0)->orderByDesc('id')->get()->filter(fn ($m) => $key($m) === $key($item));
        foreach ($mine as $m) {
            if (($give = min($qty, (int) $m->delivered_qty)) <= 0) {
                return;
            }
            $m->newQuery()->withoutGlobalScopes()->whereKey($m->id)->update(['delivered_qty' => (int) $m->delivered_qty - $give]);
            $m->delivered_qty = (int) $m->delivered_qty - $give;
            $this->syncMaterial($m);
            $qty -= $give;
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
        $tenantId = (int) Warehouse::withoutGlobalScope('tenant')->whereKey($warehouseId)->value('tenant_id');
        $lost -= $this->reserve($name, $unit, $tenantId, $lost, $warehouseId);
        if ($lost <= 0) {
            return;
        }
        $holding = $this->materialsHolding($tenantId, $name, $unit);
        // المحجوز باسم هذا المخزن لا يُعوَّض من مخزن آخر.
        $bound = $holding->where('warehouse_id', $warehouseId);
        $covered = (int) $this->stock->items($name, $unit, $tenantId, $warehouseId)->sum('reserved_quantity');
        $short = min($lost, max(0, (int) $bound->sum('reserved_qty') - $covered));
        $this->cut($bound, $short);
        if (($lost -= $short) > 0) {
            $this->cut($holding->whereNull('warehouse_id'), $lost - $this->reserve($name, $unit, $tenantId, $lost));
        }
    }

    private function cut(\Illuminate\Support\Collection $materials, int $lost): void
    {
        foreach ($materials as $m) {
            if ($lost <= 0) {
                return;
            }
            $cut = min($lost, (int) $m->reserved_qty);
            $this->hold($m, (int) $m->reserved_qty - $cut);
            $lost -= $cut;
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
        $qty = min((float) $m->available_qty, (float) $reserved + (int) $m->delivered_qty);
        $data = ['reserved_qty' => $reserved, 'available_qty' => $qty,
            'availability' => $qty <= 0 ? 'unavailable' : ($qty >= (float) $m->quantity ? 'available' : 'partial')];
        $m->newQuery()->withoutGlobalScopes()->whereKey($m->id)->update($data);
        $m->forceFill($data)->syncOriginal();
    }

    /** يعيد حجز الخامة بما تغطيه من المخزن (لا يحجز لو الكمية يدوية والمخزون لا يعرف الصنف). */
    public function syncMaterial(ClientMaterial $m): void
    {
        $this->releaseMaterial($m);
        $want = (int) ceil((float) $m->available_qty) - (int) $m->delivered_qty; // المسلَّم لا يُحجز ثانية
        $got = $want > 0 ? $this->reserve($m->name, $m->unit, (int) $m->tenant_id, $want, $m->warehouse_id) : 0;
        $m->newQuery()->whereKey($m->id)->update(['reserved_qty' => $got]);
        $m->reserved_qty = $got;
    }
}
