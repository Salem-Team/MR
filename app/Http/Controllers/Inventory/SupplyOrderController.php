<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\ClientActivity;
use App\Models\Finance\CostCenter;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class SupplyOrderController extends Controller
{
    /** أوامر مفتوحة أقدم من هذا تُحسب «متأخرة» في لوحة أوامر التوريد. */
    public const DELAYED_AFTER_DAYS = 7;

    public function index(Request $request): InertiaResponse
    {
        $canOrders = $request->user()->can('warehouses.supply_orders.view');
        $canSuppliers = $request->user()->can('warehouses.suppliers.view');
        $tab = ! $canOrders || ($canSuppliers && $request->query('tab') === 'suppliers') ? 'suppliers' : 'orders';
        $delayedBefore = now()->subDays(self::DELAYED_AFTER_DAYS);

        $orders = SupplyOrder::query()->with(['client:id,name', 'supplier:id,name', 'materials:id,supply_order_id,name,quantity,unit,availability,available_qty,ordered_qty'])
            ->withCount('materials')
            ->when($request->filled('status'), function ($q) use ($request, $delayedBefore) {
                $status = $request->status;
                if ($status === 'delayed') {
                    $q->whereIn('status', ['requested', 'ordered'])->where('requested_at', '<', $delayedBefore);
                } elseif ($status === 'in_progress') {
                    $q->whereIn('status', ['requested', 'ordered'])->where('requested_at', '>=', $delayedBefore);
                } else {
                    $q->where('status', $status);
                }
            })
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = $request->search;
                $q->where(fn ($w) => $w->where('number', 'like', "%{$s}%")
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$s}%"))
                    ->orWhereHas('supplier', fn ($c) => $c->where('name', 'like', "%{$s}%")));
            })
            ->latest('id')->paginate($this->perPage($request, 15), ['*'], 'orders_page')->withQueryString();

        // ما دخل المخزن فعلاً من كل أمر مستلم، لزر «صرف للمشروع»
        $receipts = $request->user()->can('warehouses.movements.create') && $request->user()->can('warehouses.main.view')
            ? StockMovement::with('item:id,name')->where('reference_type', SupplyOrder::class)->whereIn('reference_id', $orders->pluck('id'))->get()->groupBy('reference_id')
            : collect();

        $orders->through(fn (SupplyOrder $o) => [
                'receipts' => $receipts->get($o->id, collect())->map(fn (StockMovement $m) => ['id' => $m->id, 'item' => $m->item?->name,
                    'item_id' => $m->item_id, 'warehouse_id' => $m->warehouse_id, 'project_id' => $m->project_id])->values(),
                'id' => $o->id, 'number' => $o->number, 'status' => $o->status, 'notes' => $o->notes,
                'client' => $o->client?->name, 'client_id' => $o->client_id, 'project_id' => $o->project_id, 'supplier_id' => $o->supplier_id, 'supplier' => $o->supplier?->name,
                'materials_count' => $o->materials_count, 'requested_at' => $o->requested_at?->toDateString(),
                'is_delayed' => in_array($o->status, ['requested', 'ordered'], true)
                    && $o->requested_at && $o->requested_at->lt($delayedBefore),
                'materials' => $o->materials->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'quantity' => $m->orderQty(), 'unit' => $m->unit, 'availability' => $m->availability]),
            ]);

        $suppliers = Supplier::query()->withCount('supplyOrders')
            ->when($request->filled('s_status'), fn ($q) => $q->where('status', $request->s_status))
            ->when($request->filled('s_search'), function ($q) use ($request) {
                $s = $request->s_search;
                $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")
                    ->orWhere('contact_person', 'like', "%{$s}%")->orWhere('category', 'like', "%{$s}%"));
            })
            ->orderBy('name')->paginate($this->perPage($request, 15), ['*'], 'suppliers_page')->withQueryString();

        $open = fn () => SupplyOrder::query()->whereIn('status', ['requested', 'ordered']);
        $received = SupplyOrder::query()->where('status', 'received')->count();
        $delayed = $open()->where('requested_at', '<', $delayedBefore)->count();
        $inProgress = $open()->where('requested_at', '>=', $delayedBefore)->count();

        return Inertia::render('Inventory/Supply/Index', [
            'tab' => $tab,
            'orders' => $canOrders ? $orders : ['data' => [], 'total' => 0],
            'suppliers' => $canSuppliers ? $suppliers : ['data' => [], 'total' => 0],
            // قائمة اختيار المورد في نافذة الأمر: يحتاجها معدّل الأوامر حتى دون صلاحية عرض الموردين
            'supplierOptions' => $request->user()->can('warehouses.supply_orders.edit')
                ? Supplier::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']) : [],
            'orderStats' => $canOrders ? [
                'total' => $received + $inProgress + $delayed,
                'received' => $received,
                'in_progress' => $inProgress,
                'delayed' => $delayed,
            ] : null,
            'filters' => $request->only(['search', 'status', 's_search', 's_status']),
            'projects' => $request->user()->can('warehouses.supply_orders.edit')
                ? StockMovementController::accessibleProjects($request->user())->orderBy('name')->get(['id', 'name', 'client_id']) : [],
        ]);
    }

    /** تعيين/تغيير المورد وتعديل الملاحظات؛ المورد لا يتغير بعد الاستلام أو الإلغاء. */
    public function update(Request $request, SupplyOrder $supplyOrder)
    {
        $data = $request->validateForm([
            'supplier_id' => 'nullable|integer',
            'notes' => 'nullable|string',
            'project_id' => 'nullable|integer',
        ]);
        if (! empty($data['supplier_id']) && ! Supplier::query()->whereKey($data['supplier_id'])->exists()) {
            throw ValidationException::withMessages(['supplier_id' => 'المورد غير موجود']);
        }
        if (! in_array($supplyOrder->status, ['requested', 'ordered'], true) && ($data['supplier_id'] ?? null) != $supplyOrder->supplier_id) {
            throw ValidationException::withMessages(['supplier_id' => 'لا يمكن تغيير المورد بعد الاستلام أو الإلغاء']);
        }
        $changesProject = array_key_exists('project_id', $data) && (int) $data['project_id'] !== (int) $supplyOrder->project_id;
        if ($changesProject) {
            $data['project_id'] = MaterialReturnController::projectFor($request, (int) $supplyOrder->client_id, $data['project_id']);
        } else {
            unset($data['project_id']);
        }
        $supplyOrder->update($data);
        if ($changesProject) {
            StockMovement::query()->where('reference_type', SupplyOrder::class)->where('reference_id', $supplyOrder->id)
                ->update(['project_id' => $supplyOrder->project_id, 'cost_center_id' => CostCenter::idForProject($supplyOrder->project_id)]);
        }

        return back()->with('success', 'تم تحديث أمر التوريد');
    }

    /** إلغاء أمر في حالة "مطلوب" فقط؛ تحرير الحجز يتم في hook SupplyOrder::updated كما في المكتب الفني. */
    public function cancel(Request $request, SupplyOrder $supplyOrder)
    {
        DB::transaction(function () use ($supplyOrder, $request) {
            $order = SupplyOrder::query()->whereKey($supplyOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'requested') {
                throw ValidationException::withMessages(['status' => 'لا يمكن إلغاء الأمر إلا وهو في حالة مطلوب']);
            }
            $order->update(['status' => 'cancelled']);
            $order->materials()->update(['supply_order_id' => null]);
            ClientActivity::log($order->client_id, $request->user()->id, 'supply_order_cancelled', "إلغاء أمر التوريد {$order->number}");
        });

        return back()->with('success', 'تم إلغاء أمر التوريد');
    }

    public function destroy(SupplyOrder $supplyOrder)
    {
        if ($supplyOrder->status !== 'cancelled') {
            throw ValidationException::withMessages(['status' => 'يمكن حذف الأوامر الملغاة فقط']);
        }
        $supplyOrder->delete();

        return back()->with('success', 'تم حذف أمر التوريد');
    }
}
