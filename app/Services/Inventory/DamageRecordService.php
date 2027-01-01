<?php

namespace App\Services\Inventory;

use App\Models\DamageRecord;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Services\Finance\InventoryPostingService;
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
        bool $requiresApproval = false,
        ?int $projectId = null
    ): DamageRecord {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('الكمية يجب أن تكون أكبر من صفر');
        }
        $item = $this->rowFor($item, $warehouseId);
        if ($item->quantity < $quantity) {
            throw new \InvalidArgumentException('الكمية المتاحة غير كافية. المتاح: '.$item->quantity);
        }
        $validReasons = [DamageRecord::REASON_DAMAGE, DamageRecord::REASON_EXPIRED, DamageRecord::REASON_LOST, DamageRecord::REASON_OTHER];
        if (! in_array($reason, $validReasons)) {
            throw new \InvalidArgumentException('سبب غير صالح');
        }

        return DB::transaction(function () use ($item, $quantity, $reason, $notes, $warehouseId, $requiresApproval, $projectId) {
            $record = DamageRecord::create([
                'item_id' => $item->id,
                'warehouse_id' => $warehouseId ?? $item->warehouse_id,
                'project_id' => $projectId,
                'quantity' => $quantity,
                'reason' => $reason,
                'notes' => $notes,
                'requires_approval' => $requiresApproval,
                'approved_at' => $requiresApproval ? null : now(),
                'approved_by' => $requiresApproval ? null : auth()->id(),
                'user_id' => auth()->id(),
            ]);

            if (! $requiresApproval) {
                $movement = $this->warehouseService->removeStock(
                    $item,
                    $quantity,
                    $warehouseId ?? $item->warehouse_id,
                    'تالف/منتهي: '.($notes ?? $reason)
                );
                $movement->update(['reference_type' => DamageRecord::class, 'reference_id' => $record->id, 'project_id' => $record->project_id]);
                app(InventoryPostingService::class)->postAdjustment($movement, $item);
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
            // إعادة الفحص تحت القفل: طلبا اعتماد متزامنان لا يخصمان مرتين
            $record = DamageRecord::lockForUpdate()->findOrFail($record->id);
            if ($record->approved_at) {
                throw new \InvalidArgumentException('تم اعتماد هذا السجل مسبقاً');
            }
            $record->update([
                'approved_at' => now(),
                'approved_by' => auth()->id(),
            ]);
            $item = InventoryItem::lockForUpdate()->findOrFail($this->rowFor($record->item, $record->warehouse_id)->id);
            if ($item->quantity < $record->quantity) {
                throw new \InvalidArgumentException('الكمية المتاحة غير كافية للخصم');
            }
            $movement = $this->warehouseService->removeStock(
                $item,
                $record->quantity,
                $record->warehouse_id,
                'اعتماد تالف: '.($record->notes ?? $record->reason)
            );
            $movement->update(['reference_type' => DamageRecord::class, 'reference_id' => $record->id, 'project_id' => $record->project_id]);
            app(InventoryPostingService::class)->postAdjustment($movement, $item);
        });
    }

    /** صف الصنف في المخزن المسجل عليه التالف، لا صف مخزن آخر. */
    private function rowFor(InventoryItem $item, ?int $warehouseId): InventoryItem
    {
        if (! $warehouseId || ! $item->warehouse_id || (int) $item->warehouse_id === $warehouseId) {
            return $item;
        }

        return $item->sameProduct()->where('warehouse_id', $warehouseId)->first()
            ?? throw new \InvalidArgumentException('الصنف غير موجود في المخزن المحدد');
    }
}
