<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\InventoryItem;
use App\Services\Inventory\WarehouseService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class AssetController extends Controller
{
    /**
     * Display a listing of assets (individual items that can be assigned)
     */
    public function index(Request $request): InertiaResponse
    {
        $query = Asset::with(['inventoryItem', 'assignedUser']);
        $user = $request->user();
        if ($user && $user->shouldLimitAssetsToAssignedOnly()) {
            $query->where('assigned_to', $user->id);
        }

        // Filter by status
        if ($request->has('status') && $request->status !== '') {
            $query->where('status', $request->status);
        }

        if ($request->filled('place')) {
            $query->where('place', $request->place);
        }

        // Search
        if ($request->has('search') && $request->search !== '') {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('asset_tag', 'like', "%{$search}%")
                    ->orWhere('serial_number', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhereHas('inventoryItem', function ($query) use ($search) {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('category', 'like', "%{$search}%");
                    })
                    ->orWhereHas('assignedUser', function ($query) use ($search) {
                        $query->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $groupTabs = Asset::groupTabs($query);
        $group = $request->string('group')->toString();
        $query->inGroup($group);
        $subtypes = $group !== '' && $group !== 'all' ? Asset::subtypesOf($query) : null;

        // Filter by category (through inventory item)
        if ($request->has('category') && $request->category !== '') {
            $query->whereHas('inventoryItem', function ($q) use ($request) {
                $q->where('category', $request->category);
            });
        }

        // Sort
        $sortBy = in_array($request->get('sort_by'), ['name', 'asset_tag', 'category', 'status', 'created_at'], true) ? $request->get('sort_by') : 'created_at';
        $sortDirection = $request->get('sort_direction') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDirection);

        $assets = $query->paginate($this->perPage($request, 15))->withQueryString();

        // Get statistics in one query (نفس نطاق القائمة للموظف/مدير الفرع)
        $statsBase = Asset::query();
        if ($user && $user->shouldLimitAssetsToAssignedOnly()) {
            $statsBase->where('assigned_to', $user->id);
        }
        $statusCounts = $statsBase->selectRaw('status, count(*) as cnt')->groupBy('status')->pluck('cnt', 'status');
        $stats = [
            'total_assets' => (int) $statusCounts->sum(),
            'available' => (int) ($statusCounts['available'] ?? 0),
            'assigned' => (int) ($statusCounts['assigned'] ?? 0),
            'maintenance' => (int) ($statusCounts['maintenance'] ?? 0),
            'out_of_order' => (int) ($statusCounts['out_of_order'] ?? 0),
            'broken' => (int) ($statusCounts['broken'] ?? 0),
            'retired' => (int) ($statusCounts['retired'] ?? 0),
        ];

        // Get categories for filter (cached 5 min)
        $categories = $subtypes ?? \Illuminate\Support\Facades\Cache::remember('inventory_categories_list', 300, fn () => InventoryItem::distinct('category')->pluck('category')->filter()->values());

        // Get users for assignment (إدارة كاملة فقط)
        $users = ($user && $user->shouldLimitAssetsToAssignedOnly())
            ? collect()
            : User::where('status', 'active')->select('id', 'name', 'email')->orderBy('name')->get();

        return Inertia::render('Assets/Index', [
            'assets' => $assets,
            'stats' => $stats,
            'categories' => $categories,
            'groupTabs' => $groupTabs,
            'users' => $users,
            'places' => Asset::PLACES,
            'filters' => $request->only(['search', 'status', 'category', 'group', 'place', 'sort_by', 'sort_direction']),
        ]);
    }

    /**
     * Generate unique asset tag
     */
    private function generateAssetTag(): string
    {
        $prefix = 'AST';
        $maxAttempts = 1000;
        $attempt = 0;

        // Get the highest number from existing asset tags
        $assets = Asset::withTrashed()
            ->whereNotNull('asset_tag')
            ->where('asset_tag', 'like', $prefix.'-%')
            ->get();

        $maxNumber = 0;
        foreach ($assets as $asset) {
            $number = str_replace($prefix.'-', '', $asset->asset_tag);
            $number = (int) preg_replace('/[^0-9]/', '', $number);
            if ($number > $maxNumber) {
                $maxNumber = $number;
            }
        }

        $nextNumber = $maxNumber + 1;

        do {
            $assetTag = $prefix.'-'.str_pad((string) $nextNumber, 6, '0', STR_PAD_LEFT);
            $exists = Asset::withTrashed()->where('asset_tag', $assetTag)->exists();
            if ($exists) {
                $nextNumber++;
                $attempt++;
            }
        } while ($exists && $attempt < $maxAttempts);

        return $assetTag;
    }

    /**
     * Generate unique serial number
     */
    private function generateSerialNumber(): string
    {
        $prefix = 'SN';
        $year = date('Y');
        $maxAttempts = 1000;
        $attempt = 0;

        // Get the highest number from existing serial numbers for this year
        $assets = Asset::withTrashed()
            ->whereNotNull('serial_number')
            ->where('serial_number', 'like', $prefix.$year.'-%')
            ->get();

        $maxNumber = 0;
        foreach ($assets as $asset) {
            $number = str_replace($prefix.$year.'-', '', $asset->serial_number);
            $number = (int) preg_replace('/[^0-9]/', '', $number);
            if ($number > $maxNumber) {
                $maxNumber = $number;
            }
        }

        $nextNumber = $maxNumber + 1;

        do {
            $serialNumber = $prefix.$year.'-'.str_pad((string) $nextNumber, 6, '0', STR_PAD_LEFT);
            $exists = Asset::withTrashed()->where('serial_number', $serialNumber)->exists();
            if ($exists) {
                $nextNumber++;
                $attempt++;
            }
        } while ($exists && $attempt < $maxAttempts);

        return $serialNumber;
    }

    /**
     * Generate asset tag (API endpoint)
     */
    public function generateTag(): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'generatedTag' => $this->generateAssetTag(),
        ]);
    }

    /**
     * Generate serial number (API endpoint)
     */
    public function generateSerial(): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'generatedSerial' => $this->generateSerialNumber(),
        ]);
    }

    /**
     * Show the form for creating a new asset from inventory
     */
    public function create(Request $request): InertiaResponse
    {
        $inventoryItemId = $request->integer('inventory_item_id') ?: null;

        // جلب جميع عناصر المخزن (يمكن إضافة فلتر لسيارات فقط إذا لزم الأمر)
        $inventoryItems = InventoryItem::select('id', 'name', 'category', 'quantity', 'reserved_quantity')
            ->where('quantity', '>', 0)
            ->orderBy('name')
            ->get();

        $users = User::where('status', 'active')->select('id', 'name', 'email')->orderBy('name')->get();

        // Generate asset tag and serial number
        $generatedAssetTag = $this->generateAssetTag();
        $generatedSerialNumber = $this->generateSerialNumber();

        return Inertia::render('Assets/Create', [
            'inventoryItems' => $inventoryItems,
            'users' => $users,
            'selectedInventoryItem' => $inventoryItemId,
            'generatedAssetTag' => $generatedAssetTag,
            'generatedSerialNumber' => $generatedSerialNumber,
            'canSeePrice' => ! $request->user()?->isMoneyBlind(),
            'places' => Asset::PLACES,
        ]);
    }

    public static function storeRules(): array
    {
        return [
            'inventory_item_id' => 'required|exists:inventory_items,id',
            'asset_tag' => 'nullable|string|unique:assets,asset_tag',
            'serial_number' => 'nullable|string|max:255',
            'condition' => 'required|in:new,good,fair,damaged,retired',
            'status' => 'nullable|in:available,assigned,maintenance,out_of_order,broken,retired',
            'assigned_to' => 'nullable|exists:users,id',
            'location' => 'nullable|string',
            'place' => 'nullable|in:'.implode(',', array_keys(Asset::PLACES)),
            'notes' => 'nullable|string',
        ];
    }

    public static function updateRules(): array
    {
        return [
            'condition' => 'required|in:new,good,fair,damaged,retired',
            'status' => 'required|in:available,assigned,maintenance,out_of_order,broken,retired',
            'assigned_to' => 'nullable|exists:users,id',
            'location' => 'nullable|string',
            'place' => 'nullable|in:'.implode(',', array_keys(Asset::PLACES)),
            'notes' => 'nullable|string',
        ];
    }

    /** إنشاء أصل بعد التحقق (الإدخال اليدوي واستيراد Excel): يخصم وحدة من رصيد الصنف. */
    public function register(array $validated): Asset
    {

        // Set default status if not provided
        $validated['assigned_to'] ??= null;
        $validated['status'] = self::statusFor($validated['status'] ?? 'available', $validated['assigned_to']);

        $inventoryItem = InventoryItem::findOrFail($validated['inventory_item_id']);

        // Check if inventory has available quantity
        if ($inventoryItem->quantity <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['inventory_item_id' => 'لا يوجد مخزون متاح لهذا العنصر']);
        }

        // Generate asset_tag if not provided
        if (empty($validated['asset_tag'])) {
            $validated['asset_tag'] = $this->generateAssetTag();
        }

        // Generate serial_number if not provided
        if (empty($validated['serial_number'])) {
            $validated['serial_number'] = $this->generateSerialNumber();
        }

        if ($validated['assigned_to']) {
            $validated['assigned_at'] = now();
        }

        return DB::transaction(function () use ($validated, $inventoryItem) {
            $asset = Asset::create($validated);
            $asset->logAssignmentChange(null);
            try {
                $movement = app(WarehouseService::class)->removeStock($inventoryItem, 1, null, 'تسجيل أصل '.$asset->asset_tag);
            } catch (\InvalidArgumentException $e) {
                throw \Illuminate\Validation\ValidationException::withMessages(['inventory_item_id' => $e->getMessage()]);
            }
            $movement->update(['reference_type' => Asset::class, 'reference_id' => $asset->id]);

            return $asset;
        });
    }

    public function applyUpdate(Asset $asset, array $validated): void
    {

        // Handle assignment changes
        $validated['assigned_to'] ??= null;
        if ($validated['assigned_to'] && ! $asset->assigned_to) {
            // New assignment
            $validated['assigned_at'] = now();
        } elseif (! $validated['assigned_to'] && $asset->assigned_to) {
            // Unassignment
            $validated['assigned_at'] = null;
        } elseif ($validated['assigned_to'] && $validated['assigned_to'] != $asset->assigned_to) {
            // Transfer
            $validated['assigned_at'] = now();
        }

        $validated['status'] = self::statusFor($validated['status'] ?? $asset->status, $validated['assigned_to']);

        $previous = $asset->assigned_to;
        $asset->update($validated);
        $asset->logAssignmentChange($previous);
    }

    /** «متاح» و«معين» يتبعان وجود الحامل (النموذج يرسل «متاح» مع حامل مختار). */
    private static function statusFor(string $status, $holder): string
    {
        if (! in_array($status, ['available', 'assigned'], true)) {
            return $status;
        }

        return $holder ? 'assigned' : 'available';
    }

    /**
     * Store a newly created asset
     */
    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $this->register($request->validateForm(self::storeRules()));

        return redirect()->route('assets.index')
            ->with('success', 'تم إنشاء الأصل بنجاح');
    }

    /**
     * Show the form for editing the specified asset
     */
    public function edit(Asset $asset): InertiaResponse
    {
        $asset->load(['inventoryItem', 'assignedUser']);
        $users = User::where('status', 'active')->select('id', 'name', 'email')->orderBy('name')->get();

        return Inertia::render('Assets/Edit', [
            'places' => Asset::PLACES,
            'asset' => [
                'id' => $asset->id,
                'inventory_item_id' => $asset->inventory_item_id,
                'asset_tag' => $asset->asset_tag,
                'serial_number' => $asset->serial_number,
                'condition' => $asset->condition,
                'status' => $asset->status,
                'assigned_to' => $asset->assigned_to,
                'place' => $asset->place,
                'location' => $asset->location,
                'notes' => $asset->notes,
                'inventory_item' => [
                    'id' => $asset->inventoryItem->id,
                    'name' => $asset->inventoryItem->name,
                    'category' => $asset->inventoryItem->category,
                ],
            ],
            'users' => $users,
        ]);
    }

    /**
     * Update the specified asset
     */
    public function update(Request $request, Asset $asset): \Illuminate\Http\RedirectResponse
    {
        $this->applyUpdate($asset, $request->validateForm(self::updateRules()));

        return redirect()->route('inventory.assets.show', $asset)
            ->with('success', 'تم تحديث الأصل بنجاح');
    }

    /**
     * Display the specified asset
     */
    public function show(Asset $asset): InertiaResponse
    {
        $asset->load(['inventoryItem', 'assignedUser']);

        $authUser = auth()->user();
        if ($authUser && $authUser->shouldLimitAssetsToAssignedOnly()
            && (int) $asset->assigned_to !== (int) $authUser->id) {
            abort(403);
        }

        $imageUrl = null;
        if ($asset->inventoryItem && $asset->inventoryItem->image) {
            $imageUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($asset->inventoryItem->image);
        }

        $users = ($authUser && $authUser->shouldLimitAssetsToAssignedOnly())
            ? collect()
            : User::where('status', 'active')->select('id', 'name', 'email')->orderBy('name')->get();

        return Inertia::render('Assets/Show', [
            'places' => Asset::PLACES,
            'asset' => [
                'id' => $asset->id,
                'asset_tag' => $asset->asset_tag,
                'serial_number' => $asset->serial_number,
                'condition' => $asset->condition,
                'status' => $asset->status,
                'place' => $asset->place,
                'location' => $asset->location,
                'notes' => $asset->notes,
                'assigned_at' => $asset->assigned_at?->format('Y-m-d H:i:s'),
                'inventory_item' => [
                    'id' => $asset->inventoryItem->id,
                    'name' => $asset->inventoryItem->name,
                    'category' => $asset->inventoryItem->category,
                    'brand' => $asset->inventoryItem->brand,
                    'model' => $asset->inventoryItem->model,
                    'image' => $imageUrl,
                ],
                'assigned_user' => $asset->assignedUser ? [
                    'id' => $asset->assignedUser->id,
                    'name' => $asset->assignedUser->name,
                    'email' => $asset->assignedUser->email,
                ] : null,
            ],
            'finance' => $authUser?->isMoneyBlind() ? null : [
                'purchase_price' => $asset->purchase_price,
                'scrap_value' => $asset->scrap_value,
                'depreciation_method' => $asset->depreciation_method,
                'useful_life_months' => $asset->useful_life_months,
                'depreciation_start_date' => $asset->depreciation_start_date?->toDateString(),
                'additions' => $asset->additions()->orderBy('added_on')->get()->map(fn ($a) => [
                    'id' => $a->id, 'added_on' => $a->added_on->toDateString(), 'amount' => (float) $a->amount, 'description' => $a->description,
                ]),
                'depreciations' => $asset->depreciations()->orderByDesc('period')->get(['id', 'period', 'amount', 'journal_entry_id']),
            ],
            'users' => $users,
            'custody_logs' => $asset->custodyLogs()->with('user:id,name')->limit(50)->get()->map(fn ($l) => [
                'id' => $l->id,
                'action' => $l->action,
                'user' => $l->user?->name,
                'notes' => $l->notes,
                'at' => $l->created_at->format('Y-m-d H:i'),
            ]),
        ]);
    }

    /**
     * Assign asset to a user
     */
    public function assign(Request $request, Asset $asset): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validateForm([
            'user_id' => 'required|exists:users,id',
            'notes' => 'nullable|string',
        ]);

        try {
            $asset->assignTo($validated['user_id'], $validated['notes'] ?? null);

            return back()->with('success', 'تم تعيين الأصل بنجاح');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    /**
     * Unassign asset from user
     */
    public function unassign(Request $request, Asset $asset): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validateForm([
            'notes' => 'nullable|string',
        ]);

        try {
            $asset->unassign($validated['notes'] ?? null);

            return back()->with('success', 'تم إرجاع الأصل بنجاح');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    /**
     * Transfer asset to another user
     */
    public function transfer(Request $request, Asset $asset): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validateForm([
            'user_id' => 'required|exists:users,id',
            'notes' => 'nullable|string',
        ]);

        try {
            $asset->transferTo($validated['user_id'], $validated['notes'] ?? null);

            return back()->with('success', 'تم نقل الأصل بنجاح');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    /**
     * Remove the specified asset
     */
    public function destroy(Asset $asset): \Illuminate\Http\RedirectResponse
    {
        // الأصل يخصم وحدة عند الإنشاء ويعيدها هنا فقط؛ التالف والمتقاعد لا يعودان للمخزون.
        DB::transaction(function () use ($asset) {
            $asset = Asset::lockForUpdate()->findOrFail($asset->id); // حذف متزامن لا يعيد الوحدة مرتين
            if (! in_array($asset->status, ['broken', 'retired'], true) && ! in_array($asset->condition, ['damaged', 'retired'], true)) {
                app(WarehouseService::class)->addStock($asset->inventoryItem, 1, null, 'حذف أصل '.$asset->asset_tag)
                    ->update(['reference_type' => Asset::class, 'reference_id' => $asset->id]);
            }

            $asset->delete();
        });

        return redirect()->route('assets.index')
            ->with('success', 'تم حذف الأصل بنجاح');
    }
}
