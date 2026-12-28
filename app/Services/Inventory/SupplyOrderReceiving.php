<?php

namespace App\Services\Inventory;

use App\Contracts\StockAvailability;
use App\Models\ClientMaterial;
use App\Models\InventoryItem;
use App\Models\ModuleSetting;
use App\Models\Project;
use App\Models\StockMovement;
use App\Models\SupplyOrder;
use App\Models\Warehouse;
use App\Services\ClientMaterialService;
use App\Services\Finance\InventoryPostingService;
use App\Services\InventoryStockAvailability;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** استلام أمر توريد: يدخل خاماته المخزن (مرة واحدة) ثم يعيد حساب توفر خامات العميل. */
class SupplyOrderReceiving
{
    public function __construct(
        private WarehouseService $warehouses,
        private InventoryStockAvailability $stock,
        private ReservationService $reservations,
        private ClientMaterialService $materials,
    ) {}

    /** المخزون أعداد صحيحة: الكسر يُرفض برسالة بدل تقريبه لأعلى. */
    public static function assertWhole(string $name, float $qty, string $field): void
    {
        if (abs($qty - round($qty)) > 0.00001) {
            throw ValidationException::withMessages([$field => "كمية «{$name}» ({$qty}) فيها كسر، والمخزون بالأعداد الصحيحة. عدّل الكمية إلى عدد صحيح"]);
        }
    }

    public function receive(SupplyOrder $order): void
    {
        DB::transaction(function () use ($order) {
            if (StockMovement::withoutGlobalScopes()->where('reference_type', SupplyOrder::class)->where('reference_id', $order->id)->exists()) {
                return; // سبق الإدخال
            }
            $default = null;
            $amount = 0.0;
            // مشروع الاستلام: المحدد على الأمر، وإلا مشروع العميل الوحيد
            $projects = Project::withoutGlobalScopes()->where('client_id', $order->client_id)->whereNull('deleted_at')->limit(2)->pluck('id');
            $projectId = $order->project_id ?? ($projects->count() === 1 ? $projects->first() : null);

            foreach ($order->materials()->get() as $m) {
                // تدخل مخزن الخامة المختار، وإلا مخزن الاستلام الافتراضي.
                $warehouse = ($m->warehouse_id ? Warehouse::withoutGlobalScope('tenant')->where('tenant_id', $order->tenant_id)->where('is_active', true)->find($m->warehouse_id) : null)
                    ?? ($default ??= $this->warehouse((int) $order->tenant_id));
                self::assertWhole($m->name, $m->orderQty(), 'status');
                $qty = (int) $m->orderQty();
                $item = $this->stock->items($m->name, $m->unit, (int) $order->tenant_id, $warehouse->id)->first()
                    // صنف مسجل بلا وحدة: نزوّده ونكمّل وحدته بدل تكرار الصنف
                    ?? tap($this->stock->items($m->name, null, (int) $order->tenant_id, $warehouse->id)->first())?->update(['unit' => trim($m->unit)])
                    ?? InventoryItem::create(['warehouse_id' => $warehouse->id, 'name' => trim($m->name), 'unit' => trim($m->unit), 'quantity' => 0]);
                $movement = $this->warehouses->addStock($item, $qty, $warehouse->id, "استلام أمر التوريد {$order->number}");
                $amount += app(InventoryPostingService::class)->value($item, $qty);
                $movement->forceFill(['reference_type' => SupplyOrder::class, 'reference_id' => $order->id, 'project_id' => $projectId, 'tenant_id' => $movement->tenant_id ?? $order->tenant_id])->save();
            }

            app(InventoryPostingService::class)->postReceipt($order, $amount); // يرمي لو حساب المخزون/الموردين ناقص فيتراجع الاستلام كله
            $this->refreshClientMaterials($order);
        });
    }

    private function warehouse(int $tenantId): Warehouse
    {
        $q = Warehouse::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('is_active', true)->orderBy('id');
        $id = ModuleSetting::get('inventory.receiving_warehouse_id');
        $w = ($id ? (clone $q)->whereKey($id)->first() : null) ?? $q->first();

        return $w ?? throw ValidationException::withMessages(['status' => 'لا يوجد مخزن نشط لاستلام أمر التوريد. أنشئ مخزناً أولاً']);
    }

    /** بعد وصول المخزون: يعاد حساب خامات العميل غير المتوفرة بنفس منطق الفني، فتزول النواقص. */
    private function refreshClientMaterials(SupplyOrder $order): void
    {
        $client = $order->client()->withoutGlobalScopes()->first();
        $stock = app(StockAvailability::class);
        foreach (ClientMaterial::withoutGlobalScopes()->where('client_id', $order->client_id)->where('availability', '!=', 'available')->get() as $m) {
            $this->reservations->releaseMaterial($m); // لا يخصم حجزه القديم من متاحه
            try {
                $d = $this->materials->dataFrom($m->only(['name', 'spec', 'quantity', 'unit', 'availability', 'available_qty', 'note', 'warehouse_id']), $stock, $client, (int) $m->delivered_qty);
            } catch (ValidationException) {
                $d = null; // بيانات قديمة غير صالحة: تُترك كما هي
            }
            $d ? $m->update(['availability' => $d['availability'], 'available_qty' => $d['available_qty']]) : $this->reservations->syncMaterial($m);
        }
    }
}
