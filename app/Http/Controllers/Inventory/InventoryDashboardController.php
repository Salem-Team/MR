<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientMaterial;
use App\Models\ClientMaterialReturn;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class InventoryDashboardController extends Controller
{
    private function date(?string $v, Carbon $default): Carbon
    {
        try {
            return $v ? Carbon::parse($v) : $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    public function index(Request $request): InertiaResponse
    {
        $blind = (bool) $request->user()?->isMoneyBlind();
        $warehouseId = $request->integer('warehouse_id') ?: null;
        $clientId = $request->integer('client_id') ?: null;
        $from = $this->date($request->query('from'), today()->subDays(6))->startOfDay();
        $to = $this->date($request->query('to'), today())->endOfDay();

        $items = fn () => InventoryItem::query()->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId));
        $openOrders = fn () => SupplyOrder::query()->whereIn('status', ['requested', 'ordered'])
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId));

        $returns = fn () => ClientMaterialReturn::query()->whereBetween('created_at', [$from, $to])
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId));

        $kpis = [
            'returns' => $returns()->count(),
            'returned_qty' => (int) $returns()->where('type', 'returned')->sum('quantity'),
            'items' => $items()->count(),
            'new_items' => $items()->whereBetween('created_at', [$from, $to])->count(),
            'low_stock' => $items()->lowStock()->count(),
            'warehouses' => Warehouse::count(),
            'open_supply_orders' => $openOrders()->count(),
            'new_supply_orders' => $openOrders()->whereBetween('created_at', [$from, $to])->count(),
            'movements_today' => StockMovement::whereDate('movement_date', today())->count(),
        ];
        if (! $blind) {
            $kpis['stock_value'] = (float) $items()->selectRaw('COALESCE(SUM(purchase_price * quantity), 0) as v')->value('v');
        }

        // طلبات المكتب الفني النشطة (مرحلة الخامات غير المكتملة) والخامات غير المتوفرة بالكامل.
        $activeClientIds = ClientAssignment::query()->whereNull('completed_at')->where('stage', 'materials')
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId))->pluck('client_id')->unique();
        // shortcut: المتاح من available_qty المخزَّن عند حفظ الخامة (لا استدعاء InventoryStockAvailability لكل صف)، تحديثه يتم عند أي حفظ للخامة.
        $techRequests = ClientMaterial::query()->with('client:id,name')
            ->whereIn('client_id', $activeClientIds)->where('availability', '!=', 'available')
            ->orderBy('client_id')->orderBy('id')->limit(8)->get()
            ->map(fn ($m) => [
                'id' => $m->id, 'client' => $m->client?->name, 'name' => $m->name, 'unit' => $m->unit,
                'quantity' => (float) $m->quantity, 'available_qty' => (float) $m->available_qty,
                'shortage' => max(0, $m->missingQty()), 'availability' => $m->availability,
            ]);

        return Inertia::render('Inventory/Dashboard', [
            'kpis' => $kpis,
            'filters' => [
                'warehouse_id' => $warehouseId, 'client_id' => $clientId,
                'from' => $from->toDateString(), 'to' => $to->toDateString(),
            ],
            'warehouseOptions' => Warehouse::query()->orderBy('name')->get(['id', 'name']),
            'clientOptions' => Client::query()->orderBy('name')->limit(500)->get(['id', 'name']),
            'lowStockEnabled' => InventoryItem::lowStockThreshold() !== null,
            'recentMovements' => StockMovement::with(['item' => fn ($q) => $q->withTrashed()->select('id', 'name', 'unit'), 'warehouse:id,name', 'client:id,name', 'user:id,name'])
                ->when($warehouseId, fn ($q) => $q->where(fn ($w) => $w->where('warehouse_id', $warehouseId)
                    ->orWhere('from_warehouse_id', $warehouseId)->orWhere('to_warehouse_id', $warehouseId)))
                ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
                ->whereBetween('movement_date', [$from, $to])
                ->orderByDesc('movement_date')->orderByDesc('id')->limit(8)->get()
                ->map(fn ($m) => [
                    'id' => $m->id, 'number' => $m->number, 'type' => $m->type, 'quantity' => $m->quantity,
                    'item' => $m->item?->name, 'unit' => $m->item?->unit, 'warehouse' => $m->warehouse?->name,
                    'client' => $m->client?->name, 'user' => $m->user?->name, 'date' => $m->movement_date?->toDateString(),
                ]),
            'recentReturns' => $returns()->with(['client:id,name', 'warehouse:id,name', 'user:id,name'])->latest('id')->limit(8)->get()
                ->map(fn (ClientMaterialReturn $r) => [
                    'id' => $r->id, 'date' => $r->created_at?->format('Y-m-d'), 'client' => $r->client?->name, 'name' => $r->name, 'unit' => $r->unit,
                    'quantity' => $r->quantity, 'type' => ClientMaterialReturn::TYPES[$r->type] ?? $r->type, 'warehouse' => $r->warehouse?->name, 'user' => $r->user?->name,
                ]),
            'techRequests' => $techRequests,
            'techRequestsCount' => ClientMaterial::query()->whereIn('client_id', $activeClientIds)->where('availability', '!=', 'available')->count(),
            'supply' => [
                'suppliers' => Supplier::count(),
                'open_orders' => $kpis['open_supply_orders'],
            ],
            'stockByWarehouse' => Warehouse::query()->withCount('inventoryItems')->withSum('inventoryItems', 'quantity')
                ->orderBy('name')->get()
                ->map(fn ($w) => [
                    'id' => $w->id, 'name' => $w->name, 'type' => $w->type, 'is_active' => (bool) $w->is_active,
                    'items_count' => $w->inventory_items_count, 'quantity' => (int) $w->inventory_items_sum_quantity,
                ]),
            'warehouseTypes' => Warehouse::TYPES,
        ]);
    }
}
