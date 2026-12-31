<?php

namespace App\Services\Inventory;

use App\Models\Client;
use App\Models\ClientMaterial;
use App\Models\ClientMaterialReturn;
use App\Models\StockMovement;
use App\Models\SupplyOrder;
use App\Services\InventoryStockAvailability;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** مرتجع خامة من مخزوننا (returned) أو شراء العميل لها من بره (external). */
class MaterialReturnService
{
    public function __construct(private WarehouseService $warehouses, private InventoryStockAvailability $stock) {}

    public static function key(int $clientId, ?string $name, ?string $unit): string
    {
        return $clientId.'|'.InventoryStockAvailability::normalize($name).'|'.InventoryStockAvailability::normalize($unit);
    }

    /**
     * صافي اللي خرج من المخزن لكل (عميل + صنف): حركات الصرف غير المعكوسة ناقص المرتجع.
     * ده الحد الأقصى للمرتجع، سواء الخامة كانت في طلب العميل أو لأ.
     *
     * @return array<string, array{client_id:int, name:string, unit:string, qty:int}>
     */
    public function dispensed(?int $clientId = null, ?int $exceptReturnId = null): array
    {
        $out = [];
        $movements = StockMovement::query()->where('type', StockMovement::TYPE_OUT)->whereNotNull('client_id')
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
            ->whereNotIn('id', StockMovement::query()->where('reference_type', 'stock_movement')->select('reference_id'))
            ->with(['item' => fn ($q) => $q->withTrashed()])->get();
        foreach ($movements as $mv) {
            if (! $mv->item) {
                continue;
            }
            $key = self::key($mv->client_id, $mv->item->name, $mv->item->unit);
            $out[$key] ??= ['client_id' => (int) $mv->client_id, 'name' => $mv->item->name, 'unit' => (string) $mv->item->unit, 'qty' => 0];
            $out[$key]['qty'] += abs((int) $mv->quantity);
        }
        $returns = ClientMaterialReturn::query()->where('type', 'returned')
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
            ->when($exceptReturnId, fn ($q) => $q->whereKeyNot($exceptReturnId))->get(['client_id', 'name', 'unit', 'quantity']);
        foreach ($returns as $r) {
            $key = self::key($r->client_id, $r->name, $r->unit);
            if (isset($out[$key])) {
                $out[$key]['qty'] -= $r->quantity;
            }
        }

        return $out;
    }

    public function record(int $clientId, string $name, string $unit, string $type, int $qty, ?int $warehouseId, ?string $note, ?int $projectId = null): ClientMaterialReturn
    {
        return DB::transaction(function () use ($clientId, $name, $unit, $type, $qty, $warehouseId, $note, $projectId) {
            $client = $this->lockClient($clientId);
            $return = ClientMaterialReturn::create([
                'tenant_id' => $client->tenant_id, 'client_id' => $client->id, 'name' => $name, 'unit' => $unit,
                'type' => $type, 'quantity' => $qty, 'user_id' => auth()->id(), 'note' => $note, 'project_id' => $projectId,
            ]);
            $this->apply($return, $type, $qty, $warehouseId);

            return $return;
        });
    }

    /** التعديل = عكس تأثير العملية القديمة ثم تطبيق الجديدة (الملاحظة وحدها لا تحرك شيئاً). */
    public function update(ClientMaterialReturn $return, string $type, int $qty, ?int $warehouseId, ?string $note, ?int $projectId = null): void
    {
        DB::transaction(function () use ($return, $type, $qty, $warehouseId, $note, $projectId) {
            $this->lockClient($return->client_id);
            $return = ClientMaterialReturn::whereKey($return->id)->lockForUpdate()->firstOrFail();
            $warehouseId = $type === 'returned' ? $warehouseId : null;
            $oldProject = (int) $return->project_id;
            $moved = false;
            if ($return->type !== $type || $return->quantity !== $qty || (int) $return->warehouse_id !== (int) $warehouseId) {
                if ($return->request_qty && ! $return->client_material_id) {
                    $this->fail('quantity', 'الخامة اتحذفت من طلب العميل، يمكن تعديل الملاحظة فقط');
                }
                $this->revert($return);
                $return->project_id = $projectId;
                $this->apply($return, $type, $qty, $warehouseId);
                $moved = true;
            }
            $return->update(['note' => $note, 'project_id' => $projectId]);
            if ($projectId) {
                StockMovement::where('reference_type', ClientMaterialReturn::class)->where('reference_id', $return->id)->update(['project_id' => $projectId, 'cost_center_id' => \App\Models\Finance\CostCenter::idForProject($projectId)]);
                // تغيير المشروع وحده ينقل قيد المرتجع إلى مركز تكلفة المشروع الجديد
                $movement = StockMovement::where('reference_type', ClientMaterialReturn::class)->where('reference_id', $return->id)->latest('id')->first();
                if (! $moved && $projectId !== $oldProject && $movement?->quantity > 0) {
                    $posting = app(\App\Services\Finance\InventoryPostingService::class);
                    $posting->reverseIssueReturn($return);
                    $posting->postIssueReturn($return, $movement->item, (int) $movement->quantity, $projectId);
                }
            }
        });
    }

    private function apply(ClientMaterialReturn $return, string $type, int $qty, ?int $warehouseId): void
    {
        $m = $this->material($return);
        if ($type === 'returned') {
            $max = $this->dispensed($return->client_id, $return->id)[self::key($return->client_id, $return->name, $return->unit)]['qty'] ?? 0;
        } else {
            $max = $m ? (int) floor((float) $m->quantity - (int) $m->delivered_qty) : 0;
        }
        if ($qty < 1 || $qty > $max) {
            $this->fail('quantity', 'أقصى كمية مسموحة: '.max(0, $max));
        }
        if ($type === 'returned') {
            $this->moveStock($return, (int) $warehouseId, $qty);
        } else {
            $warehouseId = null;
        }

        // المرتجع الزيادة عن طلب العميل يدخل المخزن فقط
        $part = $type === 'returned' ? min($qty, (int) $m?->delivered_qty) : $qty;
        $cut = 0;
        $unlinked = null;
        if ($part > 0) {
            $quantity = (float) $m->quantity;
            $available = (float) $m->available_qty;
            $m->quantity = $quantity - $part;
            if ($type === 'returned') {
                $m->available_qty = max(0, $available - $part);
                $m->delivered_qty = (int) $m->delivered_qty - $part;
            } else {
                $m->available_qty = min($available, $quantity - $part);
            }
            $cut = $available - (float) $m->available_qty;
            $this->setAvailability($m);
            if ($m->availability === 'available' && $m->supply_order_id && $this->isOpen($m->supply_order_id)) {
                $unlinked = $m->supply_order_id;
                $m->supply_order_id = null;
            }
            $m->save(); // hooks الموديل تعيد الحجز وكمية أمر التوريد
        }

        $return->update(['type' => $type, 'quantity' => $qty, 'warehouse_id' => $warehouseId, 'client_material_id' => $m?->id, 'request_qty' => $part, 'available_cut' => $cut, 'unlinked_supply_order_id' => $unlinked]);
    }

    private function revert(ClientMaterialReturn $return): void
    {
        if ($return->type === 'returned') {
            $this->moveStock($return, (int) $return->warehouse_id, -$return->quantity);
        }
        if (! $return->request_qty) {
            return;
        }
        $m = ClientMaterial::whereKey($return->client_material_id)->lockForUpdate()->firstOrFail();
        if ($return->type === 'returned') {
            $m->delivered_qty = (int) $m->delivered_qty + $return->request_qty;
        }
        $m->quantity = (float) $m->quantity + $return->request_qty;
        $m->available_qty = min((float) $m->quantity, (float) $m->available_qty + $return->available_cut);
        $this->setAvailability($m);
        if ($return->unlinked_supply_order_id && ! $m->supply_order_id && $this->isOpen($return->unlinked_supply_order_id)) {
            $m->supply_order_id = $return->unlinked_supply_order_id;
        }
        $m->save();
    }

    /** خامة العميل المطابقة للصنف (الأكثر استلاماً). */
    private function material(ClientMaterialReturn $return): ?ClientMaterial
    {
        $key = self::key($return->client_id, $return->name, $return->unit);

        return ClientMaterial::where('client_id', $return->client_id)->orderByDesc('delivered_qty')->orderByDesc('id')->lockForUpdate()->get()
            ->first(fn (ClientMaterial $m) => self::key($m->client_id, $m->name, $m->unit) === $key);
    }

    private function lockClient(int $id): Client
    {
        return Client::whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /** $qty موجب = دخول للمخزن، سالب = سحبه. */
    private function moveStock(ClientMaterialReturn $return, int $warehouseId, int $qty): void
    {
        $items = $warehouseId ? $this->stock->items($return->name, $return->unit, (int) $return->tenant_id, $warehouseId) : collect();
        $item = $items->first(fn ($i) => $i->quantity >= -$qty) ?? $items->first();
        if (! $item) {
            $this->fail('warehouse_id', 'الصنف غير موجود في هذا المخزن');
        }
        $note = "مرتجع خامة رقم #{$return->id}".($qty < 0 ? ' (تعديل)' : '');
        // التعديل يعكس على مشروع الحركة السابقة لنفس المرتجع
        $projectId = $qty < 0
            ? StockMovement::where('reference_type', ClientMaterialReturn::class)->where('reference_id', $return->id)->latest('id')->value('project_id')
            : ($return->project_id ?? $this->projectOf($return));
        try {
            $movement = $qty > 0
                ? $this->warehouses->addStock($item, $qty, $warehouseId, $note)
                : $this->warehouses->removeStock($item, -$qty, $warehouseId, $note);
        } catch (\InvalidArgumentException $e) {
            $this->fail('quantity', $e->getMessage());
        }
        // reference_type يمنع عكس الحركة من صفحة الحركات بدون تعديل طلب العميل
        $movement->update(['reference_type' => ClientMaterialReturn::class, 'reference_id' => $return->id, 'project_id' => $projectId]);
        // المرتجع يعكس تكلفة المشروع بنفس سعر الشراء؛ وسحبه (تعديل) يعكس قيده
        $posting = app(\App\Services\Finance\InventoryPostingService::class);
        $qty > 0 ? $posting->postIssueReturn($return, $item, $qty, $projectId) : $posting->reverseIssueReturn($return);
    }

    /** المرتجع غير مربوط بصرف بعينه: يأخذ المشروع فقط لو كل صرف (العميل + الصنف) على مشروع واحد. */
    private function projectOf(ClientMaterialReturn $return): ?int
    {
        $key = self::key($return->client_id, $return->name, $return->unit);
        $projects = StockMovement::query()->where('type', StockMovement::TYPE_OUT)->where('client_id', $return->client_id)
            ->whereNotIn('id', StockMovement::query()->where('reference_type', 'stock_movement')->select('reference_id'))
            ->with(['item' => fn ($q) => $q->withTrashed()])->get()
            ->filter(fn (StockMovement $m) => $m->item && self::key($m->client_id, $m->item->name, $m->item->unit) === $key)
            ->pluck('project_id')->unique();

        return $projects->count() === 1 ? $projects->first() : null;
    }

    private function setAvailability(ClientMaterial $m): void
    {
        $available = (float) $m->available_qty;
        $m->availability = $available >= (float) $m->quantity ? 'available' : ($available <= 0 ? 'unavailable' : 'partial');
    }

    private function isOpen(int $orderId): bool
    {
        return in_array(SupplyOrder::whereKey($orderId)->value('status'), ['requested', 'ordered'], true);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
