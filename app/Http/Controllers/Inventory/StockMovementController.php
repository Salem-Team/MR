<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Inventory\WarehouseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class StockMovementController extends Controller
{
    public function __construct(
        protected WarehouseService $warehouseService
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $query = StockMovement::with([
            'item:id,name,category,quantity',
            'warehouse:id,name,code',
            'fromWarehouse:id,name',
            'toWarehouse:id,name',
            'user:id,name',
        ])
            ->orderByDesc('movement_date')
            ->orderByDesc('id');

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->warehouse_id);
        }
        if ($request->filled('item_id')) {
            $query->where('item_id', $request->item_id);
        }
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('from_date')) {
            $query->whereDate('movement_date', '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $query->whereDate('movement_date', '<=', $request->to_date);
        }

        $movements = $query->paginate($this->perPage($request, 20))
            ->withQueryString()
            ->through(fn ($m) => [
                'id' => $m->id,
                'type' => $m->type,
                'type_label' => StockMovement::typeLabels()[$m->type] ?? $m->type,
                'quantity' => $m->quantity,
                'previous_quantity' => $m->previous_quantity,
                'new_quantity' => $m->new_quantity,
                'movement_date' => $m->movement_date?->toISOString(),
                'notes' => $m->notes,
                'item' => $m->item ? ['id' => $m->item->id, 'name' => $m->item->name, 'category' => $m->item->category] : null,
                'warehouse' => $m->warehouse ? ['id' => $m->warehouse->id, 'name' => $m->warehouse->name] : null,
                'from_warehouse' => $m->fromWarehouse ? ['id' => $m->fromWarehouse->id, 'name' => $m->fromWarehouse->name] : null,
                'to_warehouse' => $m->toWarehouse ? ['id' => $m->toWarehouse->id, 'name' => $m->toWarehouse->name] : null,
                'user' => $m->user ? ['id' => $m->user->id, 'name' => $m->user->name] : null,
            ]);

        $warehouses = Cache::remember('warehouses_active_list', 300, fn () => Warehouse::active()->orderBy('name')->get(['id', 'name', 'code']));

        return Inertia::render('Warehouses/Movements', [
            'movements' => $movements,
            'warehouses' => $warehouses,
            'typeLabels' => StockMovement::typeLabels(),
            'filters' => $request->only(['warehouse_id', 'item_id', 'type', 'from_date', 'to_date']),
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        $warehouses = Cache::remember('warehouses_active_list', 300, fn () => Warehouse::active()->orderBy('name')->get(['id', 'name', 'code']));
        $items = InventoryItem::orderBy('name')->get(['id', 'name', 'category', 'quantity', 'warehouse_id']);

        return Inertia::render('Warehouses/MovementCreate', [
            'warehouses' => $warehouses,
            'items' => $items,
            'typeLabels' => StockMovement::typeLabels(),
        ]);
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validateForm([
            'type' => 'required|in:in,out,adjustment',
            'item_id' => 'required|exists:inventory_items,id',
            'quantity' => 'required|integer|min:1',
            'warehouse_id' => 'nullable|exists:warehouses,id',
            'notes' => 'nullable|string',
        ]);

        $item = InventoryItem::findOrFail($validated['item_id']);
        $warehouseId = $validated['warehouse_id'] ?? $item->warehouse_id;
        $notes = $validated['notes'] ?? '';

        if ($validated['type'] === 'in') {
            $this->warehouseService->addStock($item, (int) $validated['quantity'], $warehouseId, $notes);
        } elseif ($validated['type'] === 'out') {
            $this->warehouseService->removeStock($item, (int) $validated['quantity'], $warehouseId, $notes);
        } elseif ($validated['type'] === 'adjustment') {
            $newQty = (int) $validated['quantity'];
            $this->warehouseService->adjustStock($item, $newQty, $warehouseId, $notes);
        }

        return redirect()->route('warehouses.movements.index')->with('success', 'تم تسجيل الحركة بنجاح');
    }
}
