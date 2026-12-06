<?php

namespace App\Services\Inventory;

use App\Models\DamageRecord;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

class DamageRecordService
{
    public function __construct(
        protected WarehouseService $warehouseService
    ) {}

    /**
     * Record damaged/expired/lost quantity: deduct from stock and create damage record + movement.
     */
    public function recordDamage(
        InventoryItem $item,
        int $quantity,
        string $reason,
        ?string $notes = null,
        ?int $warehouseId = null,
        bool $requiresApproval = false
    ): DamageRecord {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('الكمية يجب أن تكون أكبر من صفر');
        }
        if ($item->quantity < $quantity) {
            throw new \InvalidArgumentException('الكمية المتاحة غير كافية. المتاح: '.$item->quantity);
        }
        $validReasons = [DamageRecord::REASON_DAMAGE, DamageRecord::REASON_EXPIRED, DamageRecord::REASON_LOST, DamageRecord::REASON_OTHER];
        if (! in_array($reason, $validReasons)) {
            throw new \InvalidArgumentException('سبب غير صالح');
        }

        return DB::transaction(function () use ($item, $quantity, $reason, $notes, $warehouseId, $requiresApproval) {
            $record = DamageRecord::create([
                'item_id' => $item->id,
                'warehouse_id' => $warehouseId ?? $item->warehouse_id,
                'quantity' => $quantity,
                'reason' => $reason,
                'notes' => $notes,
                'requires_approval' => $requiresApproval,
                'approved_at' => $requiresApproval ? null : now(),
                'approved_by' => $requiresApproval ? null : auth()->id(),
                'user_id' => auth()->id(),
            ]);

            if (! $requiresApproval) {
                $this->warehouseService->removeStock(
                    $item,
                    $quantity,
                    $warehouseId ?? $item->warehouse_id,
                    'تالف/منتهي: '.($notes ?? $reason)
                );
                $lastOut = StockMovement::where('item_id', $item->id)
                    ->where('type', StockMovement::TYPE_OUT)
                    ->latest('id')
                    ->first();
                if ($lastOut) {
                    $lastOut->update(['reference_type' => DamageRecord::class, 'reference_id' => $record->id]);
                }
            }

            return $record;
        });
    }

    /**
     * Approve a damage record and deduct stock.
     */
    public function approve(DamageRecord $record): void
    {
        if ($record->approved_at) {
            throw new \InvalidArgumentException('تم اعتماد هذا السجل مسبقاً');
        }

        DB::transaction(function () use ($record) {
            $record->update([
                'approved_at' => now(),
                'approved_by' => auth()->id(),
            ]);
            $item = $record->item;
            if ($item->quantity < $record->quantity) {
                throw new \InvalidArgumentException('الكمية المتاحة غير كافية للخصم');
            }
            $this->warehouseService->removeStock(
                $item,
                $record->quantity,
                $record->warehouse_id,
                'اعتماد تالف: '.($record->notes ?? $record->reason)
            );
            $mov = StockMovement::where('item_id', $item->id)
                ->where('type', StockMovement::TYPE_OUT)
                ->latest('id')
                ->first();
            if ($mov) {
                $mov->update(['reference_type' => DamageRecord::class, 'reference_id' => $record->id]);
            }
        });
    }
}
