<?php

namespace App\Services\Inventory;

use App\Models\InventoryItem;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

class WarehouseService
{
    /**
     * Add quantity to an item (stock in).
     */
    public function addStock(InventoryItem $item, int $quantity, ?int $warehouseId = null, string $notes = ''): StockMovement
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('الكمية يجب أن تكون أكبر من صفر');
        }

        return DB::transaction(function () use ($item, $quantity, $warehouseId, $notes) {
            $previous = $item->quantity;
            $item->increment('quantity', $quantity);
            $item->refresh();

            $movement = StockMovement::create([
                'warehouse_id' => $warehouseId ?? $item->warehouse_id,
                'item_id' => $item->id,
                'type' => StockMovement::TYPE_IN,
                'quantity' => $quantity,
                'previous_quantity' => $previous,
                'new_quantity' => $item->quantity,
                'user_id' => auth()->id(),
                'notes' => $notes,
                'movement_date' => now(),
            ]);

            return $movement;
        });
    }

    /**
     * Remove quantity from an item (stock out). Fails if insufficient stock.
     */
    public function removeStock(InventoryItem $item, int $quantity, ?int $warehouseId = null, string $notes = '', ?int $clientId = null, ?int $projectId = null, ?int $costCenterId = null): StockMovement
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('الكمية يجب أن تكون أكبر من صفر');
        }

        return DB::transaction(function () use ($item, $quantity, $warehouseId, $notes, $clientId, $projectId, $costCenterId) {
            $this->lockStock($item, $quantity);
            $previous = $item->quantity;
            $item->decrement('quantity', $quantity);
            $item->refresh();

            $movement = StockMovement::create([
                'warehouse_id' => $warehouseId ?? $item->warehouse_id,
                'item_id' => $item->id,
                'client_id' => $clientId,
                'project_id' => $projectId,
                'cost_center_id' => $costCenterId,
                'type' => StockMovement::TYPE_OUT,
                'quantity' => -$quantity,
                'previous_quantity' => $previous,
                'new_quantity' => $item->quantity,
                'user_id' => auth()->id(),
                'notes' => $notes,
                'movement_date' => now(),
            ]);

            $reservations = app(ReservationService::class);
            if ($clientId && ($taken = $reservations->consume($item, (int) $item->warehouse?->tenant_id, $clientId, $quantity))) {
                $movement->forceFill(['reserved_consumed' => $taken])->save();
            }
            $reservations->trim($item);
            if ($clientId) {
                app(\App\Services\Finance\InventoryPostingService::class)->postIssue($movement, $item);
            }

            return $movement;
        });
    }

    /** يقفل صف الصنف ويفحص رصيده الحالي: الفحص على نسخة قديمة يسمح بالصرف مرتين. */
    private function lockStock(InventoryItem $item, int $quantity): void
    {
        $item->quantity = InventoryItem::withTrashed()->whereKey($item->id)->lockForUpdate()->value('quantity');
        $item->syncOriginalAttribute('quantity');
        if ($item->quantity < $quantity && ! \App\Models\ModuleSetting::get('inventory.allow_negative_stock', false)) {
            throw new \InvalidArgumentException('الكمية المتاحة غير كافية. المتاح: '.$item->quantity);
        }
    }

    /**
     * Transfer stock between warehouses (or same item between locations).
     */
    public function transfer(int $itemId, int $fromWarehouseId, int $toWarehouseId, int $quantity, string $notes = ''): array
    {
        if ($fromWarehouseId === $toWarehouseId) {
            throw new \InvalidArgumentException('المخزن المصدر والهدف لا يمكن أن يكونا نفس المخزن');
        }
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('الكمية يجب أن تكون أكبر من صفر');
        }

        $item = InventoryItem::where('id', $itemId)->where('warehouse_id', $fromWarehouseId)->firstOrFail();

        return DB::transaction(function () use ($item, $fromWarehouseId, $toWarehouseId, $quantity, $notes) {
            $this->lockStock($item, $quantity);
            $item->decrement('quantity', $quantity);
            $item->refresh();
            $prevQty = $item->quantity + $quantity;

            $outMovement = StockMovement::create([
                'warehouse_id' => $fromWarehouseId,
                'item_id' => $item->id,
                'type' => StockMovement::TYPE_TRANSFER,
                'quantity' => -$quantity,
                'previous_quantity' => $prevQty,
                'new_quantity' => $item->quantity,
                'from_warehouse_id' => $fromWarehouseId,
                'to_warehouse_id' => $toWarehouseId,
                'user_id' => auth()->id(),
                'notes' => $notes,
                'movement_date' => now(),
            ]);

            $toItem = $this->rowIn($item, $toWarehouseId);
            $prevTo = $toItem->quantity;
            $toItem->increment('quantity', $quantity);
            $toItem->refresh();

            $inMovement = StockMovement::create([
                'warehouse_id' => $toWarehouseId,
                'item_id' => $toItem->id,
                'type' => StockMovement::TYPE_TRANSFER,
                'quantity' => $quantity,
                'previous_quantity' => $prevTo,
                'new_quantity' => $toItem->quantity,
                'from_warehouse_id' => $fromWarehouseId,
                'to_warehouse_id' => $toWarehouseId,
                'user_id' => auth()->id(),
                'notes' => $notes,
                'movement_date' => now(),
            ]);

            app(ReservationService::class)->trim($item); // بعد الإضافة للهدف كي ينتقل الحجز إليه

            return ['out' => $outMovement, 'in' => $inMovement];
        });
    }

    /**
     * The row of this product (name + category + unit) in a warehouse. A row with no warehouse yet is assigned to it.
     */
    public function rowIn(InventoryItem $item, int $warehouseId): InventoryItem
    {
        if ($item->warehouse_id === null) {
            $item->update(['warehouse_id' => $warehouseId]);
        }
        if ((int) $item->warehouse_id === $warehouseId) {
            return $item;
        }

        $row = InventoryItem::firstOrCreate(
            ['warehouse_id' => $warehouseId] + $item->only(['name', 'category', 'unit']),
            ['quantity' => 0, 'is_asset' => (bool) $item->is_asset] + $item->only(['asset_group', 'brand', 'model', 'description', 'purchase_price', 'depreciation_rate', 'image']),
        );

        return $row->refresh();
    }

    /**
     * إضافة صنف (الإدخال اليدوي واستيراد Excel): صف لكل مخزن، والرصيد الافتتاحي بحركة موثقة.
     *
     * @param  array<int, array{warehouse_id: ?int, quantity: int|string}>  $allocations
     */
    public function createItem(array $data, array $allocations, bool &$existed = false): InventoryItem
    {
        return DB::transaction(function () use ($data, $allocations, &$existed) {
            // نفس المنتج (اسم/فئة/وحدة) يُضاف رصيده على صفه بدل صف مكرر، حتى لو اختلفت الهمزة أو المسافات.
            $same = $allocations[0]['warehouse_id'] ? $this->matchingRows($data) : collect();
            if ($known = $same->first()) {
                // الصف الجديد في مخزن آخر يأخذ نفس الكتابة المسجلة ليبقى منتجًا واحدًا
                $data = array_merge($data, $known->only(['name', 'category', 'unit']));
            }
            $first = $same->firstWhere('warehouse_id', $allocations[0]['warehouse_id']);
            if ($first) {
                $existed = true;
                // تُملأ البيانات الفارغة فقط؛ لا نغيّر بيانات مسجلة.
                $fill = array_filter(
                    \Illuminate\Support\Arr::only($data, ['brand', 'model', 'description', 'purchase_price', 'depreciation_rate', 'image']),
                    fn ($v, $k) => $v !== null && blank($first->{$k}), ARRAY_FILTER_USE_BOTH
                );
                if ($first->is_asset && blank($first->asset_group) && ! empty($data['asset_group'])) {
                    $fill['asset_group'] = $data['asset_group'];
                }
                $first->update($fill);
                if (isset($data['image']) && ! isset($fill['image'])) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($data['image']);
                }
            } else {
                $first = InventoryItem::create(['quantity' => 0, 'warehouse_id' => $allocations[0]['warehouse_id']] + $data);
            }
            foreach ($allocations as $i => $allocation) {
                $row = $i === 0 ? $first : $this->rowIn($first, (int) $allocation['warehouse_id']);
                if ((int) $allocation['quantity'] > 0) {
                    $this->addStock($row, (int) $allocation['quantity'], null, 'رصيد افتتاحي');
                }
            }

            return $first;
        });
    }

    /**
     * Adjust quantity (plus or minus). Use for stock count corrections.
     */
    public function adjustStock(InventoryItem $item, int $newQuantity, ?int $warehouseId = null, string $notes = ''): StockMovement
    {
        $previous = $item->quantity;
        $diff = $newQuantity - $previous;
        if ($diff > 0) {
            return $this->addStock($item, $diff, $warehouseId, $notes ?: 'تسوية جرد');
        }
        if ($diff < 0) {
            return $this->removeStock($item, abs($diff), $warehouseId, $notes ?: 'تسوية جرد');
        }
        throw new \InvalidArgumentException('لا يوجد فرق في الكمية');
    }

    /** صفوف نفس المنتج مع تجاهل الفروق الشكلية؛ الوحدة الفارغة تأخذ الوحدة المسجلة إن كانت واحدة فقط. */
    public function matchingRows(array $data): \Illuminate\Support\Collection
    {
        $key = fn (?string $v): string => mb_strtolower(trim(preg_replace(
            ['/[\x{064B}-\x{0652}\x{0640}]/u', '/[أإآ]/u', '/[\s\x{00A0}]+/u'], ['', 'ا', ' '], (string) $v
        )));
        // shortcut: يقارن كل الأصناف في PHP؛ لو وصلت لآلاف الأصناف يُخزَّن المفتاح في عمود مفهرس
        $rows = InventoryItem::query()->orderBy('id')->get()
            ->filter(fn ($i) => $key($i->name) === $key($data['name']) && $key($i->category) === $key($data['category']));
        $unit = $key($data['unit'] ?? null);
        if ($unit === '' && $rows->map(fn ($i) => $key($i->unit))->unique()->count() === 1) {
            return $rows->values();
        }

        return $rows->filter(fn ($i) => $key($i->unit) === $unit)->values();
    }
}
