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
            ->whereIn('warehouse_id', Warehouse::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('is_active', true)->select('id'))
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->orderBy('id');
        $want = self::normalize($name);
        // shortcut: الاسم يُقارن في PHP بين أصناف نفس الوحدة، لو كبر المخزون كثيراً أضف عمود اسم مُطبَّع.
        $named = fn ($query) => $query->get()->filter(fn (InventoryItem $i) => self::normalize($i->name) === $want)->values();

        if ($unit === null || trim($unit) === '') {
            return $named($q->whereNull('unit'));
        }
        $exact = $named((clone $q)->whereRaw('LOWER(TRIM(unit)) = ?', [self::normalize($unit)]));

        // صنف مسجل بلا وحدة يطابق أي وحدة، ما لم يوجد صنف بنفس الوحدة
        return $exact->isNotEmpty() ? $exact : $named($q->whereNull('unit'));
    }

    /** أصناف مخازن المستأجر النشطة لاختيار الخامة، مجمّعة بالاسم والوحدة مع المتاح في كل مخزن. */
    public function options(int $tenantId): Collection
    {
        $names = Warehouse::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('is_active', true)->pluck('name', 'id');
        $free = fn (Collection $items) => (float) max(0, $items->sum(fn ($i) => max(0, $i->quantity - $i->reserved_quantity)));

        return InventoryItem::query()->whereIn('warehouse_id', $names->keys())
            ->orderBy('name')->get(['warehouse_id', 'name', 'unit', 'quantity', 'reserved_quantity', 'brand', 'model', 'description'])
            ->groupBy(fn (InventoryItem $i) => self::normalize($i->name).'|'.self::normalize($i->unit))
            ->map(fn (Collection $g) => [
                'name' => $g->first()->name,
                'unit' => $g->first()->unit,
                'free' => $free($g),
                'spec' => mb_substr((string) $g->map(fn ($i) => implode(' - ', array_filter([$i->brand, $i->model, $i->description])))->first(fn ($s) => $s !== ''), 0, 255),
                'warehouses' => $g->groupBy('warehouse_id')->map(fn (Collection $w, $id) => ['id' => (int) $id, 'name' => $names[$id], 'free' => $free($w)])->values(),
            ])->values();
    }

    public function availableQty(string $name, ?string $unit, int $tenantId, ?int $warehouseId = null): ?float
    {
        $items = $this->items($name, $unit, $tenantId, $warehouseId);

        // صنف معروف في مخزن آخر = صفر في المخزن المختار، لا "غير معروف".
        return $items->isEmpty() && (! $warehouseId || $this->items($name, $unit, $tenantId)->isEmpty()) ? null : (float) max(0, $items->sum(fn ($i) => max(0, $i->quantity - $i->reserved_quantity)));
    }
}
