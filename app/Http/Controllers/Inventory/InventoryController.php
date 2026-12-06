<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class InventoryController extends Controller
{
    /**
     * Display main inventory page with tabs for inventory and assets
     */
    public function index(Request $request): InertiaResponse
    {
        $activeTab = $request->get('tab', 'inventory'); // 'inventory' or 'assets'

        // Get inventory items for inventory tab
        $inventoryQuery = InventoryItem::query();
        if ($request->has('search') && $request->search !== '') {
            $search = $request->search;
            $inventoryQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }
        if ($request->has('category') && $request->category !== '') {
            $inventoryQuery->where('category', $request->category);
        }
        $inventoryItems = $inventoryQuery->orderBy('created_at', 'desc')
            ->paginate(15)
            ->withQueryString()
            ->through(function ($item) {
                $imageUrl = null;
                if ($item->image) {
                    $imageUrl = Storage::disk('public')->url($item->image);
                }

                return [
                    'id' => $item->id,
                    'name' => $item->name,
                    'category' => $item->category,
                    'quantity' => $item->quantity,
                    'is_low_stock' => $item->is_low_stock,
                    'brand' => $item->brand,
                    'model' => $item->model,
                    'purchase_price' => $item->purchase_price,
                    'depreciation_rate' => $item->depreciation_rate,
                    'description' => $item->description,
                    'image' => $imageUrl,
                    'created_at' => $item->created_at,
                ];
            });

        // Get assets for assets tab
        $assetsQuery = \App\Models\Asset::with(['inventoryItem', 'assignedUser']);
        if ($request->has('asset_search') && $request->asset_search !== '') {
            $search = $request->asset_search;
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
        if ($request->has('asset_status') && $request->asset_status !== '') {
            $assetsQuery->where('status', $request->asset_status);
        }
        $assets = $assetsQuery->orderBy('created_at', 'desc')
            ->paginate(15)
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

        // Get statistics
        $inventoryStats = [
            'total_items' => InventoryItem::count(),
            'total_quantity' => InventoryItem::sum('quantity'),
            'categories_count' => InventoryItem::distinct('category')->count('category'),
            'low_stock_count' => InventoryItem::lowStock()->count(),
            'low_stock_enabled' => InventoryItem::lowStockThreshold() !== null,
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

        // Get categories
        $categories = InventoryItem::distinct('category')->pluck('category')->filter();

        // Get users for assignment
        $users = User::where('status', 'active')->select('id', 'name', 'email')->orderBy('name')->get();

        return Inertia::render('Inventory/Index', [
            'activeTab' => $activeTab,
            'inventoryItems' => $inventoryItems,
            'assets' => $assets,
            'inventoryStats' => $inventoryStats,
            'assetStats' => $assetStats,
            'categories' => $categories,
            'users' => $users,
            'filters' => $request->only(['search', 'category', 'asset_search', 'asset_status']),
        ]);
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
        $categories = InventoryItem::distinct('category')->pluck('category')->filter();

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
    public function create(): InertiaResponse
    {
        $categories = InventoryItem::distinct('category')->pluck('category')->filter();

        return Inertia::render('Inventory/Inventory/Create', [
            'categories' => $categories,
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
            'purchase_price' => 'nullable|numeric|min:0',
            'depreciation_rate' => 'nullable|numeric|min:0|max:100',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:10240',
        ]);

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
            $inventoryItem = InventoryItem::create($validated);

            // إذا كان الطلب من صفحة إضافة أصل، نعيد إلى نفس الصفحة مع العنصر الجديد
            $referer = $request->header('referer');
            if ($referer && (str_contains($referer, '/assets/create') || str_contains($referer, '/inventory/assets/create'))) {
                return redirect()->route('assets.create', [
                    'inventory_item_id' => $inventoryItem->id,
                ])->with('success', 'تم إضافة العنصر بنجاح. يمكنك الآن اختياره من القائمة.');
            }

            return redirect()->route('warehouses.index')->with('success', 'تم إضافة العنصر بنجاح');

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
    public function show(InventoryItem $inventory): InertiaResponse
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
                'is_low_stock' => $inventory->is_low_stock,
                'description' => $inventory->description,
                'brand' => $inventory->brand,
                'model' => $inventory->model,
                'purchase_price' => $inventory->purchase_price,
                'depreciation_rate' => $inventory->depreciation_rate,
                'image' => $imageUrl,
                'assets' => $inventory->assets,
            ],
        ]);
    }

    /**
     * Show the form for editing the specified inventory item
     */
    public function edit(InventoryItem $inventory): InertiaResponse
    {
        $categories = InventoryItem::distinct('category')->pluck('category')->filter();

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
                'purchase_price' => $inventory->purchase_price,
                'depreciation_rate' => $inventory->depreciation_rate,
                'image' => $imageUrl,
            ],
            'categories' => $categories,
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
            'purchase_price' => 'nullable|numeric|min:0',
            'depreciation_rate' => 'nullable|numeric|min:0|max:100',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
        ]);

        // Handle image upload
        if ($request->hasFile('image')) {
            // Delete old image
            if ($inventory->image) {
                Storage::disk('public')->delete($inventory->image);
            }

            $validated['image'] = $request->file('image')->store('inventory', 'public');
        }

        $inventory->update($validated);

        return redirect()->route('warehouses.index')
            ->with('success', 'تم تحديث العنصر بنجاح');
    }

    /**
     * Remove the specified inventory item
     */
    public function destroy(InventoryItem $inventory): \Illuminate\Http\RedirectResponse
    {
        // Delete image
        if ($inventory->image) {
            Storage::disk('public')->delete($inventory->image);
        }

        $inventory->delete();

        return redirect()->route('warehouses.index')
            ->with('success', 'تم حذف العنصر بنجاح');
    }
}
