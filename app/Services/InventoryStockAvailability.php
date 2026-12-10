<?php

namespace App\Services;

use App\Contracts\StockAvailability;
use App\Models\InventoryItem;
use App\Models\Warehouse;
use Illuminate\Support\Collection;

/** المتاح = SUM(quantity - reserved_quantity) في مخازن المستأجر النشطة؛ null لو لا يوجد صنف مطابق إطلاقاً. */
class InventoryStockAvailability implements StockAvailability
{
    public static function normalize(?string $s): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $s)));
    }

    /** الأصناف المطابقة بالاسم المُطبَّع والوحدة في مخازن المستأجر النشطة. */
    public function items(string $name, ?string $unit, int $tenantId, ?int $warehouseId = null): Collection
    {
        $q = InventoryItem::query()
            ->whereIn('warehouse_id', Warehouse::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('is_active', true)->select('id'))
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->orderBy('id');
        $unit === null || trim($unit) === '' ? $q->whereNull('unit') : $q->whereRaw('LOWER(TRIM(unit)) = ?', [self::normalize($unit)]);
        $want = self::normalize($name);

        // shortcut: الاسم يُقارن في PHP بين أصناف نفس الوحدة، لو كبر المخزون كثيراً أضف عمود اسم مُطبَّع.
        return $q->get()->filter(fn (InventoryItem $i) => self::normalize($i->name) === $want)->values();
    }

    public function availableQty(string $name, ?string $unit, int $tenantId): ?float
    {
        $items = $this->items($name, $unit, $tenantId);

        return $items->isEmpty() ? null : (float) max(0, $items->sum(fn ($i) => max(0, $i->quantity - $i->reserved_quantity)));
    }
}
