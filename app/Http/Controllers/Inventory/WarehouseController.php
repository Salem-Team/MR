<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class WarehouseController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $query = Warehouse::query()->withCount('inventoryItems');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('code', 'like', "%{$s}%")
                    ->orWhere('location', 'like', "%{$s}%");
            });
        }
        if ($request->filled('active')) {
            if ($request->active === '1') {
                $query->active();
            } elseif ($request->active === '0') {
                $query->where('is_active', false);
            }
        }

        $warehouses = $query->orderBy('name')
            ->paginate($this->perPage($request, 15))
            ->withQueryString()
            ->through(fn ($w) => [
                'id' => $w->id,
                'name' => $w->name,
                'code' => $w->code,
                'location' => $w->location,
                'description' => $w->description,
                'is_active' => $w->is_active,
                'inventory_items_count' => $w->inventory_items_count,
                'created_at' => $w->created_at?->toISOString(),
            ]);

        return Inertia::render('Warehouses/Index', [
            'warehouses' => $warehouses,
            'filters' => $request->only(['search', 'active']),
        ]);
    }

    public function create(): InertiaResponse
    {
        return Inertia::render('Warehouses/Create');
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50|unique:warehouses,code',
            'location' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);
        $validated['is_active'] = $request->boolean('is_active', true);

        Warehouse::create($validated);

        return redirect()->route('warehouses.index')->with('success', 'تم إنشاء المخزن بنجاح');
    }

    public function show(Warehouse $warehouse): InertiaResponse
    {
        $warehouse->loadCount('inventoryItems');
        $warehouse->load(['inventoryItems' => fn ($q) => $q->orderBy('name')->limit(50)]);

        return Inertia::render('Warehouses/Show', [
            'warehouse' => [
                'id' => $warehouse->id,
                'name' => $warehouse->name,
                'code' => $warehouse->code,
                'location' => $warehouse->location,
                'description' => $warehouse->description,
                'is_active' => $warehouse->is_active,
                'inventory_items_count' => $warehouse->inventory_items_count,
                'inventory_items' => $warehouse->inventoryItems->map(fn ($i) => [
                    'id' => $i->id,
                    'name' => $i->name,
                    'category' => $i->category,
                    'quantity' => $i->quantity,
                ]),
            ],
        ]);
    }

    public function edit(Warehouse $warehouse): InertiaResponse
    {
        return Inertia::render('Warehouses/Edit', [
            'warehouse' => [
                'id' => $warehouse->id,
                'name' => $warehouse->name,
                'code' => $warehouse->code,
                'location' => $warehouse->location,
                'description' => $warehouse->description,
                'is_active' => $warehouse->is_active,
            ],
        ]);
    }

    public function update(Request $request, Warehouse $warehouse): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50|unique:warehouses,code,'.$warehouse->id,
            'location' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);
        $validated['is_active'] = $request->boolean('is_active', true);

        $warehouse->update($validated);

        return redirect()->route('warehouses.show', $warehouse)->with('success', 'تم تحديث المخزن بنجاح');
    }

    public function destroy(Warehouse $warehouse): \Illuminate\Http\RedirectResponse
    {
        if ($warehouse->inventoryItems()->where('quantity', '>', 0)->exists()) {
            return redirect()->back()->withErrors(['error' => 'لا يمكن حذف مخزن يحتوي على كميات. انقل أو صفِ الأصناف أولاً.']);
        }
        $warehouse->delete();

        return redirect()->route('warehouses.index')->with('success', 'تم حذف المخزن بنجاح');
    }
}
