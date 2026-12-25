<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\Warehouse;
use App\Services\Inventory\WarehouseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class StockTransferController extends Controller
{
    public function __construct(
        protected WarehouseService $warehouseService
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $movements = \App\Models\StockMovement::with(['item:id,name,category', 'fromWarehouse:id,name', 'toWarehouse:id,name', 'user:id,name'])
            ->where('type', 'transfer')
            ->where('quantity', '<', 0) // كل تحويل يُسجَّل حركتين (خارج + داخل)؛ نعرض الخارجة فقط
            ->orderByDesc('movement_date')
            ->paginate($this->perPage($request, 20))
            ->withQueryString()
            ->through(fn ($m) => [
                'id' => $m->id,
                'quantity' => abs($m->quantity),
                'movement_date' => $m->movement_date?->toISOString(),
                'notes' => $m->notes,
                'item' => $m->item ? ['id' => $m->item->id, 'name' => $m->item->name] : null,
                'from_warehouse' => $m->fromWarehouse ? ['id' => $m->fromWarehouse->id, 'name' => $m->fromWarehouse->name] : null,
                'to_warehouse' => $m->toWarehouse ? ['id' => $m->toWarehouse->id, 'name' => $m->toWarehouse->name] : null,
                'user' => $m->user ? ['name' => $m->user->name] : null,
            ]);

        $warehouses = Cache::remember('warehouses_active_list', 300, fn () => Warehouse::active()->orderBy('name')->get(['id', 'name', 'code']));

        return Inertia::render('Warehouses/Transfers', [
            'transfers' => $movements,
            'warehouses' => $warehouses,
            'filters' => $request->only(['from_warehouse_id', 'to_warehouse_id']),
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        $warehouses = Cache::remember('warehouses_active_list', 300, fn () => Warehouse::active()->orderBy('name')->get(['id', 'name', 'code']));
        $items = InventoryItem::with('warehouse:id,name')
            ->where('quantity', '>', 0)
            ->orderBy('name')
            ->get(['id', 'name', 'category', 'quantity', 'warehouse_id']);

        return Inertia::render('Warehouses/TransferCreate', [
            'warehouses' => $warehouses,
            'items' => $items,
        ]);
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validateForm([
            'item_id' => 'required|exists:inventory_items,id',
            'from_warehouse_id' => 'required|exists:warehouses,id,deleted_at,NULL',
            'to_warehouse_id' => 'required|exists:warehouses,id,deleted_at,NULL',
            'quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string',
        ]);

        if ($validated['from_warehouse_id'] == $validated['to_warehouse_id']) {
            return back()->withErrors(['to_warehouse_id' => 'يجب اختيار مخزن هدف مختلف عن المصدر']);
        }

        $item = InventoryItem::findOrFail($validated['item_id']);
        if ($item->warehouse_id != $validated['from_warehouse_id']) {
            return back()->withErrors(['item_id' => 'العنصر المحدد غير موجود في المخزن المصدر']);
        }

        try {
            $this->warehouseService->transfer(
                (int) $validated['item_id'],
                (int) $validated['from_warehouse_id'],
                (int) $validated['to_warehouse_id'],
                (int) $validated['quantity'],
                $validated['notes'] ?? ''
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('warehouses.transfers.index')->with('success', 'تم التحويل بنجاح');
    }
}
