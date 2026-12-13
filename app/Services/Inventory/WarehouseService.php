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
    public function removeStock(InventoryItem $item, int $quantity, ?int $warehouseId = null, string $notes = '', ?int $clientId = null): StockMovement
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('الكمية يجب أن تكون أكبر من صفر');
        }
        if ($item->quantity < $quantity && ! \App\Models\ModuleSetting::get('inventory.allow_negative_stock', false)) {
            throw new \InvalidArgumentException('الكمية المتاحة غير كافية. المتاح: '.$item->quantity);
        }

        return DB::transaction(function () use ($item, $quantity, $warehouseId, $notes, $clientId) {
            $previous = $item->quantity;
            $item->decrement('quantity', $quantity);
            $item->refresh();

            $movement = StockMovement::create([
                'warehouse_id' => $warehouseId ?? $item->warehouse_id,
                'item_id' => $item->id,
                'client_id' => $clientId,
                'type' => StockMovement::TYPE_OUT,
                'quantity' => -$quantity,
                'previous_quantity' => $previous,
                'new_quantity' => $item->quantity,
                'user_id' => auth()->id(),
                'notes' => $notes,
                'movement_date' => now(),
            ]);

            // shortcut: صرف للعميل صاحب الحجز لا يمس الحجز (استهلاك الحجز عند التسليم قرار منتج مفتوح).
            $reservations = app(ReservationService::class);
            $tenantId = (int) $item->warehouse?->tenant_id;
            if (! $clientId || ! $reservations->materialsHolding($tenantId, $item->name, $item->unit)->contains('client_id', $clientId)) {
                $reservations->trim($item);
            }

            return $movement;
        });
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
        if ($item->quantity < $quantity && ! \App\Models\ModuleSetting::get('inventory.allow_negative_stock', false)) {
            throw new \InvalidArgumentException('الكمية المتاحة غير كافية. المتاح: '.$item->quantity);
        }

        return DB::transaction(function () use ($item, $fromWarehouseId, $toWarehouseId, $quantity, $notes) {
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
            ['quantity' => 0] + $item->only(['brand', 'model', 'description', 'purchase_price', 'depreciation_rate', 'image']),
        );

        return $row->refresh();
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
}
