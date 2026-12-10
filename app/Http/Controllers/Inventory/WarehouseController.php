<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class WarehouseController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $query = Warehouse::query()
            ->with('client:id,name')
            ->withCount('inventoryItems')
            ->withSum('inventoryItems as total_balance', 'quantity');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('code', 'like', "%{$s}%")
                    ->orWhere('location', 'like', "%{$s}%");
            });
        }
        if ($request->filled('type') && isset(Warehouse::TYPES[$request->type])) {
            $query->where('type', $request->type);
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
                'type' => $w->type,
                'type_label' => Warehouse::TYPES[$w->type] ?? $w->type,
                'capacity' => $w->capacity,
                'client' => $w->client ? ['id' => $w->client->id, 'name' => $w->client->name] : null,
                'description' => $w->description,
                'is_active' => $w->is_active,
                'inventory_items_count' => $w->inventory_items_count,
                'total_balance' => (int) ($w->total_balance ?? 0),
                'created_at' => $w->created_at?->toISOString(),
            ]);

        $statsBase = Warehouse::query();
        $stats = [
            'total' => (clone $statsBase)->count(),
            'main' => (clone $statsBase)->where('type', 'main')->count(),
            'site' => (clone $statsBase)->where('type', 'site')->count(),
            'inactive' => (clone $statsBase)->where('is_active', false)->count(),
        ];

        return Inertia::render('Warehouses/Index', [
            'warehouses' => $warehouses,
            'types' => Warehouse::TYPES,
            'stats' => $stats,
            'filters' => $request->only(['search', 'active', 'type']),
        ]);
    }

    public function create(): InertiaResponse
    {
        return Inertia::render('Warehouses/Create', ['types' => Warehouse::TYPES, 'clients' => Client::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'type' => 'sometimes|in:main,site,sub',
            'client_id' => ['nullable', 'integer', fn ($a, $v, $fail) => Client::whereKey($v)->exists() ?: $fail('العميل/المشروع غير موجود.')],
            'capacity' => 'nullable|integer|min:0',
            'code' => 'nullable|string|max:50|unique:warehouses,code',
            'location' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ], [
            'name.required' => 'اسم المخزن مطلوب.',
            'type.in' => 'نوع المخزن غير صالح.',
            'code.unique' => 'كود المخزن مستخدم من قبل.',
            'capacity.integer' => 'السعة يجب أن تكون رقماً صحيحاً.',
            'capacity.min' => 'السعة لا يمكن أن تكون سالبة.',
        ]);
        $validated['is_active'] = $request->boolean('is_active', true);

        Warehouse::create($validated);

        return redirect()->route('warehouses.index')->with('success', 'تم إنشاء المخزن بنجاح');
    }

    public function show(Warehouse $warehouse): InertiaResponse
    {
        $warehouse->loadCount('inventoryItems')->load('client:id,name');
        $warehouse->load(['inventoryItems' => fn ($q) => $q->orderBy('name')->limit(50)]);

        return Inertia::render('Warehouses/Show', [
            'warehouse' => [
                'id' => $warehouse->id,
                'name' => $warehouse->name,
                'code' => $warehouse->code,
                'location' => $warehouse->location,
                'type' => $warehouse->type,
                'type_label' => Warehouse::TYPES[$warehouse->type] ?? $warehouse->type,
                'capacity' => $warehouse->capacity,
                'client_id' => $warehouse->client_id,
                'client' => $warehouse->client ? ['id' => $warehouse->client->id, 'name' => $warehouse->client->name] : null,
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
                'type' => $warehouse->type,
                'type_label' => Warehouse::TYPES[$warehouse->type] ?? $warehouse->type,
                'capacity' => $warehouse->capacity,
                'client_id' => $warehouse->client_id,
                'client' => $warehouse->client ? ['id' => $warehouse->client->id, 'name' => $warehouse->client->name] : null,
                'description' => $warehouse->description,
                'is_active' => $warehouse->is_active,
            ],
            'types' => Warehouse::TYPES,
            'clients' => Client::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Warehouse $warehouse): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'type' => 'sometimes|in:main,site,sub',
            'client_id' => ['nullable', 'integer', fn ($a, $v, $fail) => Client::whereKey($v)->exists() ?: $fail('العميل/المشروع غير موجود.')],
            'capacity' => 'nullable|integer|min:0',
            'code' => 'nullable|string|max:50|unique:warehouses,code,'.$warehouse->id,
            'location' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ], [
            'name.required' => 'اسم المخزن مطلوب.',
            'type.in' => 'نوع المخزن غير صالح.',
            'code.unique' => 'كود المخزن مستخدم من قبل.',
            'capacity.integer' => 'السعة يجب أن تكون رقماً صحيحاً.',
            'capacity.min' => 'السعة لا يمكن أن تكون سالبة.',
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
