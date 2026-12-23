<?php

namespace App\Services\Inventory;

use App\Models\InventoryItem;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Services\Finance\AutoPostingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** اعتماد الجرد: حركة تسوية لكل فرق، وقيده بين المخزون (1400) وفروقات الجرد (5600) بسعر الشراء. */
class StockCountService extends AutoPostingService
{
    public function __construct(private WarehouseService $warehouses) {}

    public function approve(StockCount $count): void
    {
        DB::transaction(function () use ($count) {
            $count = StockCount::whereKey($count->id)->lockForUpdate()->firstOrFail();
            if ($count->status !== 'draft') {
                $this->fail('الجرد معتمد بالفعل');
            }
            if ($count->lines()->whereNull('counted_qty')->exists()) {
                $this->fail('أدخل الكمية الفعلية لكل الأصناف قبل الاعتماد (صفر إن لم يوجد)');
            }
            foreach ($count->lines()->get() as $line) {
                $diff = $line->counted_qty - $line->system_qty;
                if ($diff === 0) {
                    continue;
                }
                $item = InventoryItem::whereKey($line->item_id)->lockForUpdate()->first();
                if (! $item) {
                    $this->fail('صنف في الجرد تم حذفه، أنشئ جرداً جديداً');
                }
                // الفرق يُطبَّق على الرصيد الحالي فتبقى حركات ما بعد فتح الجرد
                $new = (int) $item->quantity + $diff;
                if ($new < 0) {
                    $this->fail("رصيد {$item->name} الحالي لا يسمح بتسوية العجز، أعد الجرد");
                }
                $movement = $this->warehouses->adjustStock($item, $new, $count->warehouse_id, "تسوية جرد رقم #{$count->id}");
                $movement->update(['type' => StockMovement::TYPE_ADJUSTMENT, 'reference_type' => StockCount::class, 'reference_id' => $count->id]);
                $this->postVariance($count, $item, $diff);
            }
            $count->update(['status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now()]);
        });
    }

    private function postVariance(StockCount $count, InventoryItem $item, int $diff): void
    {
        $amount = round(abs($diff) * (float) $item->purchase_price, 2);
        if ($amount <= 0) {
            return; // صنف بلا سعر شراء: لا قيمة تُقيَّد
        }
        $tid = $count->tenant_id;
        $stock = $this->accountOrCreate($tid, 'assets', '1400', 'المخزون');
        $variance = $this->accountOrCreate($tid, 'expenses', '5600', 'فروقات الجرد');
        $this->postPair([
            'tenant_id' => $tid, 'entry_date' => now(), 'reference_type' => StockCount::class, 'reference_id' => $count->id,
            'description' => "فرق جرد #{$count->id} - {$item->name}", 'narration' => 'قيد تلقائي من اعتماد الجرد',
        ], $diff > 0 ? $stock : $variance, $diff > 0 ? $variance : $stock, $amount);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['count' => $message]);
    }
}
