<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class VehicleController extends Controller
{
    /**
     * Display a listing of vehicles
     */
    public function index(Request $request): InertiaResponse
    {
        $query = Vehicle::with(['asset'])->orderBy('name');

        // Apply filters
        if ($request->filled('source_type')) {
            $query->where('source_type', $request->source_type);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('plate_number', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%");
            });
        }

        $vehicles = $query->paginate(15)->through(function ($vehicle) {
            return [
                'id' => $vehicle->id,
                'name' => $vehicle->name,
                'plate_number' => $vehicle->plate_number,
                'type' => $vehicle->type,
                'brand' => $vehicle->brand,
                'model' => $vehicle->model,
                'year' => $vehicle->year,
                'source_type' => $vehicle->source_type,
                'source_type_label' => $vehicle->source_type_label,
                'status' => $vehicle->status,
                'status_label' => $vehicle->status_label,
                'rental_company' => $vehicle->rental_company,
                'rental_cost' => (float) $vehicle->rental_cost,
            ];
        });

        // Get statistics
        $stats = [
            'total' => Vehicle::count(),
            'available' => Vehicle::where('status', 'available')->count(),
            'in_use' => Vehicle::where('status', 'in_use')->count(),
            'maintenance' => Vehicle::where('status', 'maintenance')->count(),
            'assets' => Vehicle::where('source_type', 'asset')->count(),
            'rented' => Vehicle::where('source_type', 'rented')->count(),
        ];

        return Inertia::render('Transport/Vehicles/Index', [
            'vehicles' => $vehicles,
            'stats' => $stats,
            'filters' => $request->only(['source_type', 'status', 'search']),
        ]);
    }

    /**
     * Show the form for creating a new vehicle
     */
    public function create(): InertiaResponse
    {
        // جلب جميع الأصول المتاحة
        $assets = Asset::where('status', 'available')
            ->whereHas('inventoryItem') // فقط الأصول التي لها عنصر مخزني
            ->with('inventoryItem:id,name,category')
            ->get()
            ->map(function ($asset) {
                return [
                    'id' => $asset->id,
                    'asset_tag' => $asset->asset_tag,
                    'serial_number' => $asset->serial_number,
                    'inventory_item_id' => $asset->inventory_item_id,
                    'inventoryItem' => $asset->inventoryItem ? [
                        'id' => $asset->inventoryItem->id,
                        'name' => $asset->inventoryItem->name,
                        'category' => $asset->inventoryItem->category,
                    ] : null,
                ];
            });

        // جلب عناصر المخزن التي هي سيارات (لإظهارها في رسالة توضيحية)
        $vehicleInventoryItems = \App\Models\InventoryItem::where(function ($q) {
            $q->where('category', 'سيارة')
                ->orWhere('category', 'vehicle')
                ->orWhere('category', 'car')
                ->orWhere('category', 'vehicles')
                ->orWhere('category', 'cars')
                ->orWhere('name', 'like', '%سيارة%')
                ->orWhere('name', 'like', '%vehicle%')
                ->orWhere('name', 'like', '%car%');
        })->get(['id', 'name', 'category']);

        return Inertia::render('Transport/Vehicles/Create', [
            'assets' => $assets,
            'vehicleInventoryItems' => $vehicleInventoryItems,
        ]);
    }

    /**
     * Store a newly created vehicle
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validateForm([
            'name' => 'required_if:source_type,rented|nullable|string|max:255',
            'plate_number' => 'required|string|max:50|unique:vehicles,plate_number',
            'type' => 'nullable|string|max:100',
            'brand' => 'nullable|string|max:100',
            'model' => 'nullable|string|max:100',
            'year' => 'nullable|integer|min:1900|max:'.(now()->year + 1),
            'color' => 'nullable|string|max:50',
            'source_type' => 'required|in:asset,rented',
            'asset_id' => 'required_if:source_type,asset|exists:assets,id',
            'rental_company' => 'required_if:source_type,rented|string|max:255',
            'rental_contact' => 'nullable|string|max:255',
            'rental_cost' => 'nullable|numeric|min:0',
            'status' => 'required|in:available,in_use,maintenance,out_of_service',
            'notes' => 'nullable|string',
        ]);

        // إذا كانت السيارة من الأصول، نأخذ الاسم من الأصل
        if ($validated['source_type'] === 'asset' && $validated['asset_id']) {
            $asset = Asset::find($validated['asset_id']);
            if ($asset) {
                // نستخدم asset_tag كاسم للسيارة
                $validated['name'] = $asset->asset_tag ?? 'سيارة '.$asset->id;
            }
        }

        DB::beginTransaction();
        try {
            $vehicle = Vehicle::create($validated);

            // إذا كانت السيارة من الأصول، نحدث حالة الأصل إلى "معين"
            if ($validated['source_type'] === 'asset' && $validated['asset_id']) {
                $asset = Asset::find($validated['asset_id']);
                if ($asset && $asset->status === 'available') {
                    $asset->update(['status' => 'assigned']);
                }
            }

            DB::commit();

            return redirect()
                ->route('transport.vehicles.show', $vehicle)
                ->with('success', 'تم إنشاء السيارة بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->withInput()
                ->withErrors(['error' => 'فشل في إنشاء السيارة: '.$e->getMessage()]);
        }
    }

    /**
     * Display the specified vehicle
     */
    public function show(Vehicle $vehicle): InertiaResponse
    {
        $vehicle->load(['asset', 'trips' => function ($query) {
            $query->orderByDesc('trip_date')->limit(10);
        }]);

        return Inertia::render('Transport/Vehicles/Show', [
            'vehicle' => [
                'id' => $vehicle->id,
                'name' => $vehicle->name,
                'plate_number' => $vehicle->plate_number,
                'type' => $vehicle->type,
                'brand' => $vehicle->brand,
                'model' => $vehicle->model,
                'year' => $vehicle->year,
                'color' => $vehicle->color,
                'source_type' => $vehicle->source_type,
                'source_type_label' => $vehicle->source_type_label,
                'asset' => $vehicle->asset ? [
                    'id' => $vehicle->asset->id,
                    'asset_tag' => $vehicle->asset->asset_tag,
                ] : null,
                'rental_company' => $vehicle->rental_company,
                'rental_contact' => $vehicle->rental_contact,
                'rental_cost' => (float) $vehicle->rental_cost,
                'status' => $vehicle->status,
                'status_label' => $vehicle->status_label,
                'notes' => $vehicle->notes,
                'trips_count' => $vehicle->trips()->count(),
                'total_cost' => (float) $vehicle->trips()->sum('cost'),
                'total_distance' => (float) $vehicle->trips()->sum('distance_km'),
                'recent_trips' => $vehicle->trips->map(function ($trip) {
                    return [
                        'id' => $trip->id,
                        'trip_name' => $trip->trip_name,
                        'trip_date' => $trip->trip_date->format('Y-m-d'),
                        'cost' => (float) $trip->cost,
                    ];
                }),
            ],
        ]);
    }

    /**
     * Show the form for editing the specified vehicle
     */
    public function edit(Vehicle $vehicle): InertiaResponse
    {
        return Inertia::render('Transport/Vehicles/Edit', [
            'vehicle' => [
                'id' => $vehicle->id,
                'name' => $vehicle->name,
                'plate_number' => $vehicle->plate_number,
                'type' => $vehicle->type,
                'brand' => $vehicle->brand,
                'model' => $vehicle->model,
                'year' => $vehicle->year,
                'color' => $vehicle->color,
                'source_type' => $vehicle->source_type,
                'asset_id' => $vehicle->asset_id,
                'rental_company' => $vehicle->rental_company,
                'rental_contact' => $vehicle->rental_contact,
                'rental_cost' => (float) $vehicle->rental_cost,
                'status' => $vehicle->status,
                'notes' => $vehicle->notes,
            ],
            'assets' => Asset::where('status', 'available')->get(['id', 'asset_tag', 'serial_number']),
        ]);
    }

    /**
     * Update the specified vehicle
     */
    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'plate_number' => 'required|string|max:50|unique:vehicles,plate_number,'.$vehicle->id,
            'type' => 'nullable|string|max:100',
            'brand' => 'nullable|string|max:100',
            'model' => 'nullable|string|max:100',
            'year' => 'nullable|integer|min:1900|max:'.(now()->year + 1),
            'color' => 'nullable|string|max:50',
            'source_type' => 'required|in:asset,rented',
            'asset_id' => 'required_if:source_type,asset|exists:assets,id',
            'rental_company' => 'required_if:source_type,rented|string|max:255',
            'rental_contact' => 'nullable|string|max:255',
            'rental_cost' => 'nullable|numeric|min:0',
            'status' => 'required|in:available,in_use,maintenance,out_of_service',
            'notes' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $vehicle->update($validated);

            DB::commit();

            return redirect()
                ->route('transport.vehicles.show', $vehicle)
                ->with('success', 'تم تحديث السيارة بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->withInput()
                ->withErrors(['error' => 'فشل في تحديث السيارة: '.$e->getMessage()]);
        }
    }

    /**
     * Remove the specified vehicle
     */
    public function destroy(Vehicle $vehicle): RedirectResponse
    {
        $this->authorize('transport.vehicles.delete');

        // Check if vehicle has trips
        if ($vehicle->trips()->count() > 0) {
            return back()->withErrors(['error' => 'لا يمكن حذف سيارة لها رحلات مسجلة']);
        }

        DB::beginTransaction();
        try {
            $vehicle->delete();

            DB::commit();

            return redirect()
                ->route('transport.vehicles.index')
                ->with('success', 'تم حذف السيارة بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل في حذف السيارة']);
        }
    }
}
