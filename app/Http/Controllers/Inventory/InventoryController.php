<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use App\Models\Warehouse;
use App\Models\User;
use App\Services\Inventory\WarehouseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class InventoryController extends Controller
{
    public function __construct(protected WarehouseService $warehouseService) {}

    /**
     * Display main inventory page with tabs for inventory and assets
     */
    public function index(Request $request): InertiaResponse
    {
        $canAssets = (bool) $request->user()?->can('assets.main.view');
        $activeTab = $canAssets ? $request->get('tab', 'inventory') : 'inventory'; // 'inventory' or 'assets'
        $blind = (bool) $request->user()?->isMoneyBlind(); // الأدوار العمياء مالياً: لا أسعار
        $threshold = InventoryItem::lowStockThreshold();

        // Get inventory items for inventory tab
        $inventoryQuery = InventoryItem::query();
        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $inventoryQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhere('asset_tag', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }
        if ($request->filled('category')) {
            $inventoryQuery->where('category', $request->category);
        }
        if ($request->filled('stock_status')) {
            $this->applyStockStatusFilter($inventoryQuery, $request->string('stock_status')->toString(), $threshold);
        }

        $sortBy = in_array($request->get('sort_by'), ['name', 'category', 'quantity', 'created_at'], true) ? $request->get('sort_by') : 'created_at';
        $sortDir = $request->get('sort_direction') === 'asc' ? 'asc' : 'desc';
        $inventoryItems = $inventoryQuery->with('warehouse:id,name')->orderBy($sortBy, $sortDir)
            ->paginate($this->perPage($request, 10))
            ->withQueryString()
            ->through(function ($item) use ($blind, $threshold) {
                $qty = (int) $item->quantity;
                $stockStatus = $this->resolveStockStatus($item->free_quantity, $threshold);

                return [
                    'id' => $item->id,
                    'code' => $item->asset_tag ?: sprintf('IT-%05d', $item->id),
                    'name' => $item->name,
                    'category' => $item->category,
                    'unit' => $item->unit,
                    'warehouse' => $item->warehouse?->name,
                    'quantity' => $qty,
                    'reserved' => (int) $item->reserved_quantity,
                    'min_level' => $threshold,
                    'stock_status' => $stockStatus,
                    'is_low_stock' => $item->is_low_stock,
                    'brand' => $item->brand,
                    'model' => $item->model,
                    'depreciation_rate' => $item->depreciation_rate,
                    'description' => $item->description,
                    'image' => $item->image ? Storage::disk('public')->url($item->image) : null,
                    'created_at' => $item->created_at,
                ] + ($blind ? [] : ['purchase_price' => $item->purchase_price]);
            });

        // Get assets for assets tab
        $assetsQuery = \App\Models\Asset::with(['inventoryItem', 'assignedUser']);
        if ($request->filled('asset_search')) {
            $search = $request->string('asset_search')->toString();
            $assetsQuery->where(function ($q) use ($search) {
                $q->where('asset_tag', 'like', "%{$search}%")
                    ->orWhere('serial_number', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhereHas('inventoryItem', function ($query) use ($search) {
                        $query->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('assignedUser', function ($query) use ($search) {
                        $query->where('name', 'like', "%{$search}%");
                    });
            });
        }
        if ($request->filled('asset_status')) {
            $assetsQuery->where('status', $request->asset_status);
        }
        $assets = $assetsQuery->orderBy('created_at', 'desc')
            ->paginate($this->perPage($request, 10))
            ->withQueryString()
            ->through(function ($asset) {
                return [
                    'id' => $asset->id,
                    'asset_tag' => $asset->asset_tag,
                    'serial_number' => $asset->serial_number,
                    'condition' => $asset->condition,
                    'status' => $asset->status,
                    'location' => $asset->location,
                    'inventory_item' => $asset->inventoryItem ? [
                        'id' => $asset->inventoryItem->id,
                        'name' => $asset->inventoryItem->name,
                        'category' => $asset->inventoryItem->category,
                        'image' => $asset->inventoryItem->image ? Storage::disk('public')->url($asset->inventoryItem->image) : null,
                    ] : null,
                    'assigned_user' => $asset->assignedUser ? [
                        'id' => $asset->assignedUser->id,
                        'name' => $asset->assignedUser->name,
                        'email' => $asset->assignedUser->email,
                    ] : null,
                ];
            });

        $totalItems = InventoryItem::count();
        $outOfStock = InventoryItem::whereRaw(InventoryItem::FREE_SQL.' <= 0')->count();
        $partial = $threshold === null
            ? 0
            : InventoryItem::whereRaw(InventoryItem::FREE_SQL.' > 0')->whereRaw(InventoryItem::FREE_SQL.' <= ?', [$threshold])->count();
        $available = max($totalItems - $outOfStock - $partial, 0);

        $inventoryStats = [
            'total_items' => $totalItems,
            'available' => $available,
            'partial' => $partial,
            'out_of_stock' => $outOfStock,
            'total_quantity' => InventoryItem::sum('quantity'),
            'categories_count' => InventoryItem::distinct('category')->count('category'),
            'low_stock_count' => InventoryItem::lowStock()->count(),
            'low_stock_enabled' => $threshold !== null,
            'min_level' => $threshold,
        ];

        $assetStats = [
            'total_assets' => \App\Models\Asset::count(),
            'available' => \App\Models\Asset::where('status', 'available')->count(),
            'assigned' => \App\Models\Asset::where('status', 'assigned')->count(),
            'maintenance' => \App\Models\Asset::where('status', 'maintenance')->count(),
            'out_of_order' => \App\Models\Asset::where('status', 'out_of_order')->count(),
            'broken' => \App\Models\Asset::where('status', 'broken')->count(),
            'retired' => \App\Models\Asset::where('status', 'retired')->count(),
        ];

        $categoryRows = InventoryItem::query()
            ->selectRaw('category, COUNT(*) as items_count')
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->groupBy('category')
            ->orderByDesc('items_count')
            ->get();

        $categories = $categoryRows->map(fn ($row) => [
            'name' => $row->category,
            'count' => (int) $row->items_count,
        ])->values();

        $users = User::where('status', 'active')->select('id', 'name', 'email')->orderBy('name')->get();

        return Inertia::render('Inventory/Index', [
            'activeTab' => $activeTab,
            'inventoryItems' => $inventoryItems,
            'assets' => $canAssets ? $assets : new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15),
            'inventoryStats' => $inventoryStats,
            'assetStats' => $canAssets ? $assetStats : array_fill_keys(array_keys($assetStats), 0),
            'categories' => $categories,
            'users' => $users,
            'filters' => $request->only(['search', 'category', 'sort_by', 'sort_direction', 'stock_status', 'asset_search', 'asset_status', 'per_page']),
        ]);
    }

    private function resolveStockStatus(int $quantity, ?int $threshold): string
    {
        if ($quantity <= 0) {
            return 'unavailable';
        }

        if ($threshold !== null && $quantity <= $threshold) {
            return 'partial';
        }

        return 'available';
    }

    private function applyStockStatusFilter($query, string $status, ?int $threshold): void
    {
        $free = InventoryItem::FREE_SQL;
        match ($status) {
            'unavailable', 'out' => $query->whereRaw("$free <= 0"),
            'partial', 'low' => $threshold === null
                ? $query->whereRaw('1 = 0')
                : $query->whereRaw("$free > 0")->whereRaw("$free <= ?", [$threshold]),
            'available' => $query->whereRaw("$free > ?", [max($threshold ?? 0, 0)]),
            default => null,
        };
    }

    /**
     * Display a listing of inventory items (stock) - for separate page if needed
     */
    public function itemsIndex(Request $request): InertiaResponse
    {
        $query = InventoryItem::query();

        // Filter by category
        if ($request->has('category') && $request->category !== '') {
            $query->where('category', $request->category);
        }

        // Search
        if ($request->has('search') && $request->search !== '') {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%");
            });
        }

        // Sort
        $sortBy = $request->get('sort_by', 'created_at');
        $sortDirection = $request->get('sort_direction', 'desc');
        $query->orderBy($sortBy, $sortDirection);

        $items = $query->paginate($this->perPage($request, 15))->withQueryString();

        // Get statistics
        $stats = [
            'total_items' => InventoryItem::count(),
            'total_quantity' => InventoryItem::sum('quantity'),
            'categories_count' => InventoryItem::distinct('category')->count('category'),
        ];

        // Get categories for filter
        $categories = InventoryItem::distinct('category')->pluck('category')->filter()->values();

        return Inertia::render('Inventory/Inventory/Index', [
            'items' => $items,
            'stats' => $stats,
            'categories' => $categories,
            'filters' => $request->only(['search', 'category', 'sort_by', 'sort_direction']),
        ]);
    }

    /**
     * Show the form for creating a new inventory item
     */
    public function create(Request $request): InertiaResponse
    {
        $categories = InventoryItem::distinct('category')->pluck('category')->filter()->values();

        return Inertia::render('Inventory/Inventory/Create', [
            'categories' => $categories,
            'warehouses' => $this->activeWarehouses(),
            'units' => InventoryItem::whereNotNull('unit')->distinct()->pluck('unit'),
            'canSeePrice' => ! $request->user()?->isMoneyBlind(),
        ]);
    }

    /**
     * Store a newly created inventory item
     */
    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'quantity' => 'required|integer|min:0',
            'description' => 'nullable|string',
            'brand' => 'nullable|string|max:255',
            'model' => 'nullable|string|max:255',
            'purchase_price' => $request->user()?->isMoneyBlind() ? 'prohibited' : 'nullable|numeric|min:0',
            'depreciation_rate' => 'nullable|numeric|min:0|max:100',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:10240',
            'unit' => 'nullable|string|max:50',
            'is_asset' => 'boolean',
            'stock' => 'nullable|array',
            'stock.*.warehouse_id' => ['required', 'distinct', Rule::in($this->activeWarehouses()->pluck('id'))],
            'stock.*.quantity' => 'required|integer|min:0',
        ], [
            'stock.*.warehouse_id.required' => 'اختر المخزن.',
            'stock.*.warehouse_id.distinct' => 'المخزن مكرر.',
            'stock.*.warehouse_id.in' => 'المخزن غير موجود.',
            'stock.*.quantity.required' => 'اكتب الكمية.',
        ]);
        $stock = $validated['stock'] ?? [];
        unset($validated['stock']);

        try {
            // Ensure the inventory directory exists
            Storage::disk('public')->makeDirectory('inventory');

            // Handle image upload - store as string path (not JSON)
            if ($request->hasFile('image')) {
                $file = $request->file('image');
                if ($file && $file->isValid()) {
                    $imagePath = $file->store('inventory', 'public');
                    $validated['image'] = $imagePath;
                }
            }

            // Create the inventory item
            // صف لكل مخزن مختار؛ بدون مخازن (صفحة إضافة أصل) صف واحد كالسابق
            $allocations = $stock ?: [['warehouse_id' => null, 'quantity' => $validated['quantity']]];
            $existed = false;
            $inventoryItem = DB::transaction(function () use ($validated, $allocations, &$existed) {
                // نفس المنتج (اسم/فئة/وحدة) في المخزن يُضاف رصيده على صفه بدل صف مكرر.
                $first = $allocations[0]['warehouse_id'] ? InventoryItem::query()
                    ->where('warehouse_id', $allocations[0]['warehouse_id'])
                    ->where('name', $validated['name'])->where('category', $validated['category'])->where('unit', $validated['unit'] ?? null)
                    ->orderBy('id')->first() : null;
                if ($first) {
                    $existed = true;
                    // تُملأ البيانات الفارغة فقط؛ لا نغيّر بيانات مسجلة.
                    $fill = array_filter(
                        \Illuminate\Support\Arr::only($validated, ['brand', 'model', 'description', 'purchase_price', 'depreciation_rate', 'image']),
                        fn ($v, $k) => $v !== null && blank($first->{$k}), ARRAY_FILTER_USE_BOTH
                    );
                    $first->update($fill);
                    if (isset($validated['image']) && ! isset($fill['image'])) {
                        Storage::disk('public')->delete($validated['image']);
                    }
                } else {
                    $first = InventoryItem::create(['quantity' => 0, 'warehouse_id' => $allocations[0]['warehouse_id']] + $validated);
                }
                foreach ($allocations as $i => $allocation) {
                    $row = $i === 0 ? $first : $this->warehouseService->rowIn($first, (int) $allocation['warehouse_id']);
                    if ((int) $allocation['quantity'] > 0) {
                        $this->warehouseService->addStock($row, (int) $allocation['quantity'], null, 'رصيد افتتاحي');
                    }
                }

                return $first;
            });

            // إذا كان الطلب من صفحة إضافة أصل، نعيد إلى نفس الصفحة مع العنصر الجديد
            $referer = $request->header('referer');
            if ($referer && (str_contains($referer, '/assets/create') || str_contains($referer, '/inventory/assets/create'))) {
                return redirect()->route('assets.create', [
                    'inventory_item_id' => $inventoryItem->id,
                ])->with('success', 'تم إضافة العنصر بنجاح. يمكنك الآن اختياره من القائمة.');
            }

            return redirect()->route('inventory.items.index')->with('success', $existed ? 'الصنف موجود بالفعل، تمت إضافة الكمية على رصيده' : 'تم إضافة العنصر بنجاح');

        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()
                ->withInput()
                ->withErrors($e->errors());
        } catch (\Exception $e) {
            return back()
                ->withInput()
                ->withErrors(['error' => 'فشل في إضافة العنصر: '.$e->getMessage()]);
        }
    }

    /**
     * Display the specified inventory item
     */
    public function show(Request $request, InventoryItem $inventory): InertiaResponse
    {
        $inventory->load('assets.assignedUser');

        $imageUrl = null;
        if ($inventory->image) {
            $imageUrl = Storage::disk('public')->url($inventory->image);
        }

        return Inertia::render('Inventory/Inventory/Show', [
            'item' => [
                'id' => $inventory->id,
                'name' => $inventory->name,
                'category' => $inventory->category,
                'quantity' => $inventory->quantity,
                'reserved' => (int) $inventory->reserved_quantity,
                'is_low_stock' => $inventory->is_low_stock,
                'description' => $inventory->description,
                'brand' => $inventory->brand,
                'model' => $inventory->model,
                'depreciation_rate' => $inventory->depreciation_rate,
                'image' => $imageUrl,
                'assets' => $inventory->assets,
                'unit' => $inventory->unit,
                'is_asset' => (bool) $inventory->is_asset,
                'warehouse_id' => $inventory->warehouse_id,
                'stock' => $inventory->sameProduct()->with('warehouse:id,name')->orderBy('id')->get()
                    ->map(fn (InventoryItem $row) => [
                        'id' => $row->id,
                        'warehouse' => $row->warehouse?->name,
                        'quantity' => (int) $row->quantity,
                        'reserved' => (int) $row->reserved_quantity,
                    ]),
            ] + ($request->user()?->isMoneyBlind() ? [] : ['purchase_price' => $inventory->purchase_price]),
            'warehouses' => $this->activeWarehouses(),
        ]);
    }

    /**
     * Show the form for editing the specified inventory item
     */
    public function edit(Request $request, InventoryItem $inventory): InertiaResponse
    {
        $categories = InventoryItem::distinct('category')->pluck('category')->filter()->values();

        $imageUrl = null;
        if ($inventory->image) {
            $imageUrl = Storage::disk('public')->url($inventory->image);
        }

        return Inertia::render('Inventory/Inventory/Edit', [
            'item' => [
                'id' => $inventory->id,
                'name' => $inventory->name,
                'category' => $inventory->category,
                'quantity' => $inventory->quantity,
                'description' => $inventory->description,
                'brand' => $inventory->brand,
                'model' => $inventory->model,
                'depreciation_rate' => $inventory->depreciation_rate,
                'image' => $imageUrl,
                'unit' => $inventory->unit,
                'is_asset' => (bool) $inventory->is_asset,
                'warehouse_id' => $inventory->warehouse_id,
            ] + ($request->user()?->isMoneyBlind() ? [] : ['purchase_price' => $inventory->purchase_price]),
            'categories' => $categories,
            'warehouses' => $this->activeWarehouses(),
            'units' => InventoryItem::whereNotNull('unit')->distinct()->pluck('unit'),
        ]);
    }

    /**
     * Update the specified inventory item
     */
    public function update(Request $request, InventoryItem $inventory): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'quantity' => 'required|integer|min:0',
            'description' => 'nullable|string',
            'brand' => 'nullable|string|max:255',
            'model' => 'nullable|string|max:255',
            'purchase_price' => $request->user()?->isMoneyBlind() ? 'prohibited' : 'nullable|numeric|min:0',
            'depreciation_rate' => 'nullable|numeric|min:0|max:100',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
            'unit' => 'nullable|string|max:50',
            'is_asset' => 'boolean',
            'warehouse_id' => ['nullable', Rule::in($this->activeWarehouses()->pluck('id'))],
        ]);

        // المخزن يُحدد هنا لصنف بلا مخزن فقط؛ النقل بعد ذلك يمر عبر التحويل
        if ($inventory->warehouse_id !== null || empty($validated['warehouse_id'])) {
            unset($validated['warehouse_id']);
        }

        // Handle image upload
        if ($request->hasFile('image')) {
            // Delete old image
            $inventory->deleteImageIfUnshared();

            $validated['image'] = $request->file('image')->store('inventory', 'public');
        }

        $newQty = (int) $validated['quantity'];
        unset($validated['quantity']);
        $inventory->update($validated);
        if ($newQty !== (int) $inventory->quantity) { // تغيير الكمية يمر عبر حركة مخزون موثّقة
            try {
                $this->warehouseService->adjustStock($inventory, $newQty, null, 'تعديل من بطاقة الصنف');
            } catch (\InvalidArgumentException $e) {
                return back()->withErrors(['quantity' => $e->getMessage()]);
            }
        }

        return redirect()->route('inventory.items.index')
            ->with('success', 'تم تحديث العنصر بنجاح');
    }

    /**
     * Remove the specified inventory item
     */
    public function destroy(InventoryItem $inventory): \Illuminate\Http\RedirectResponse
    {
        $inventory->deleteImageIfUnshared();

        $inventory->delete();

        return redirect()->route('inventory.items.index')
            ->with('success', 'تم حذف العنصر بنجاح');
    }

    /**
     * توزيع كمية من مخزن الصنف على عدة مخازن في خطوة واحدة.
     */
    public function distribute(Request $request, InventoryItem $inventory): \Illuminate\Http\RedirectResponse
    {
        abort_if($inventory->warehouse_id === null, 422, 'حدد مخزن الصنف أولاً.');
        $validated = $request->validateForm([
            'rows' => 'required|array|min:1',
            'rows.*.warehouse_id' => ['required', 'distinct', Rule::in($this->activeWarehouses()->pluck('id')->reject(fn ($id) => $id === (int) $inventory->warehouse_id))],
            'rows.*.quantity' => 'required|integer|min:1',
        ], [
            'rows.required' => 'اكتب كمية لمخزن واحد على الأقل.',
            'rows.*.warehouse_id.in' => 'المخزن غير صالح.',
        ]);

        $total = array_sum(array_column($validated['rows'], 'quantity'));
        if ($total > $inventory->quantity) {
            return back()->withErrors(['rows' => "المطلوب {$total} أكبر من الموجود {$inventory->quantity}."]);
        }

        DB::transaction(function () use ($inventory, $validated) {
            foreach ($validated['rows'] as $row) {
                $this->warehouseService->transfer($inventory->id, (int) $inventory->warehouse_id, (int) $row['warehouse_id'], (int) $row['quantity'], 'توزيع على المخازن');
            }
        });

        return back()->with('success', 'تم التوزيع بنجاح');
    }

    private function activeWarehouses(): \Illuminate\Support\Collection
    {
        return Warehouse::active()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Quick stock change: add, remove, or set to counted quantity. Always writes a StockMovement.
     */
    public function adjustStock(Request $request, InventoryItem $inventory): \Illuminate\Http\RedirectResponse
    {
        $v = $request->validateForm([
            'mode' => 'required|in:add,remove,set',
            'quantity' => 'required|integer|min:0',
            'reason' => 'required|string|max:500',
        ]);
        $qty = (int) $v['quantity'];

        try {
            match ($v['mode']) {
                'add' => $this->warehouseService->addStock($inventory, $qty, null, $v['reason']),
                'remove' => $this->warehouseService->removeStock($inventory, $qty, null, $v['reason']),
                'set' => $this->warehouseService->adjustStock($inventory, $qty, null, $v['reason']),
            };
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['quantity' => $e->getMessage()]);
        }

        return back()->with('success', 'تم تعديل الكمية بنجاح');
    }
}
