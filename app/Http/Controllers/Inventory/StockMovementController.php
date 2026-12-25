<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\WarehouseService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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
            'client:id,name',
        ])
            ->orderByDesc('movement_date')
            ->orderByDesc('id');

        self::applyFilters($query, $request);

        $movements = $query->paginate($this->perPage($request, 20))->withQueryString();
        $reversed = StockMovement::where('reference_type', 'stock_movement')
            ->whereIn('reference_id', $movements->pluck('id'))->pluck('reference_id');
        $movements->through(fn ($m) => [
                'id' => $m->id,
                'number' => $m->number,
                'client' => $m->client ? ['id' => $m->client->id, 'name' => $m->client->name] : null,
                'type' => $m->type,
                'type_label' => StockMovement::typeLabels()[$m->type] ?? $m->type,
                'quantity' => $m->quantity,
                'previous_quantity' => $m->previous_quantity,
                'new_quantity' => $m->new_quantity,
                'movement_date' => $m->movement_date?->toISOString(),
                'notes' => $m->notes,
                'can_reverse' => $m->reference_type === null && in_array($m->type, ['in', 'out', 'adjustment'], true) && ! $reversed->contains($m->id),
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
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'filters' => $request->only(['client_id', 'warehouse_id', 'item_id', 'type', 'from_date', 'to_date']),
        ]);
    }

    /** فلاتر القائمة، مشتركة مع التصدير. */
    public static function applyFilters(\Illuminate\Database\Eloquent\Builder $query, Request $request): void
    {
        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->warehouse_id);
        }
        if ($request->filled('client_id')) {
            $query->where('client_id', $request->client_id);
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
    }

    public function create(Request $request): InertiaResponse
    {
        $warehouses = Cache::remember('warehouses_active_list', 300, fn () => Warehouse::active()->orderBy('name')->get(['id', 'name', 'code']));
        $items = InventoryItem::orderBy('name')->get(['id', 'name', 'category', 'quantity', 'reserved_quantity', 'warehouse_id']);

        return Inertia::render('Warehouses/MovementCreate', [
            'warehouses' => $warehouses,
            'items' => $items,
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'projects' => self::accessibleProjects($request->user())->orderBy('name')->get(['id', 'name', 'client_id']),
            'typeLabels' => StockMovement::typeLabels(),
        ]);
    }

    /** نفس قاعدة ProjectChatAuthorizationService::canAccessProject كاستعلام. */
    public static function accessibleProjects(User $user): \Illuminate\Database\Eloquent\Builder
    {
        return Project::query()->visibleTo($user)
            ->when($user->role !== 'client' && ! $user->hasPermission('work.projects.view'), fn ($q) => $q->where(fn ($w) => $w
                ->where('projects.project_manager_id', $user->id)
                ->orWhereHas('teamMembers', fn ($m) => $m->where('user_id', $user->id))));
    }

    public const MESSAGES = [
        'type.required' => 'نوع الحركة مطلوب.',
        'type.in' => 'نوع الحركة غير صالح.',
        'item_id.required' => 'العنصر مطلوب.',
        'item_id.exists' => 'العنصر غير موجود.',
        'quantity.required' => 'الكمية مطلوبة.',
        'quantity.min' => 'الكمية يجب أن تكون 1 على الأقل.',
        'warehouse_id.exists' => 'المخزن غير موجود.',
        'client_id.required_if' => 'اختيار العميل/المشروع مطلوب في الصرف.',
        'supplier_id.required_with' => 'اختر المورد لتسجيل قيمة الاستلام.',
        'unit_price.required_with' => 'أدخل سعر الوحدة للاستلام من مورد.',
        'unit_price.min' => 'سعر الوحدة يجب أن يكون أكبر من صفر.',
    ];

    public static function rules(): array
    {
        return [
            'type' => 'required|in:in,out,adjustment',
            'item_id' => 'required|exists:inventory_items,id',
            'quantity' => 'required|integer|min:1',
            'warehouse_id' => 'nullable|exists:warehouses,id,deleted_at,NULL',
            'client_id' => ['required_if:type,out', 'nullable', 'integer', fn ($a, $v, $fail) => Client::whereKey($v)->exists() ?: $fail('العميل/المشروع غير موجود.')],
            'project_id' => 'nullable|integer',
            'notes' => 'nullable|string',
            'cost_center' => 'nullable|string|max:150',
            'supplier_id' => ['nullable', 'required_with:unit_price', 'integer', fn ($a, $v, $fail) => Supplier::whereKey($v)->exists() ?: $fail('المورد غير موجود.')],
            'unit_price' => 'nullable|required_with:supplier_id|numeric|min:0.01',
        ];
    }

    /** تسجيل حركة بعد التحقق (الإدخال اليدوي واستيراد Excel). */
    public function record(array $validated): StockMovement
    {
        // معاملة: فشل القيد يلغي الحركة والرصيد معاً
        return \Illuminate\Support\Facades\DB::transaction(fn () => $this->apply($validated));
    }

    private function apply(array $validated): StockMovement
    {
        $item = InventoryItem::findOrFail($validated['item_id']);
        $warehouseId = $validated['warehouse_id'] ?? $item->warehouse_id;
        $notes = $validated['notes'] ?? '';

        // المشروع اختياري وللصرف فقط؛ يُفحص قبل أي تغيير في المخزون
        $projectId = $validated['type'] === 'out' ? ($validated['project_id'] ?? null) : null;
        if ($projectId) {
            $project = self::accessibleProjects(auth()->user())->find($projectId);
            if (! $project) {
                throw ValidationException::withMessages(['project_id' => 'المشروع غير موجود أو لا تملك صلاحية الوصول إليه.']);
            }
            if ((int) $project->client_id !== (int) ($validated['client_id'] ?? 0)) {
                throw ValidationException::withMessages(['project_id' => 'المشروع لا يخص العميل المختار.']);
            }
        }

        // مخزن مختلف عن مخزن الصنف: الحركة تقع على صف المنتج في ذلك المخزن
        if ($warehouseId && (int) $warehouseId !== (int) $item->warehouse_id) {
            if ($validated['type'] === 'in') {
                $item = $this->warehouseService->rowIn($item, (int) $warehouseId);
            } elseif ($item->warehouse_id !== null) {
                $item = $item->sameProduct()->where('warehouse_id', $warehouseId)->first();
                if (! $item) {
                    throw ValidationException::withMessages(['warehouse_id' => 'الصنف غير موجود في هذا المخزن.']);
                }
            }
        }

        try {
            if ($validated['type'] === 'in') {
                $movement = $this->warehouseService->addStock($item, (int) $validated['quantity'], $warehouseId, $notes);
                if (! empty($validated['supplier_id']) && ! empty($validated['unit_price'])) {
                    app(\App\Services\Finance\InventoryPostingService::class)
                        ->postManualReceipt($movement, $item, (int) $validated['supplier_id'], (float) $validated['unit_price']);
                    // shortcut: السعر يُسجَّل للصنف الذي بلا سعر فقط، عند الحاجة لمتوسط التكلفة يُحسب هنا
                    if ((float) $item->purchase_price <= 0) {
                        $item->update(['purchase_price' => $validated['unit_price']]);
                    }
                }
            } elseif ($validated['type'] === 'out') {
                $movement = $this->warehouseService->removeStock($item, (int) $validated['quantity'], $warehouseId, $notes, $validated['client_id'] ?? null);
            } else {
                $movement = $this->warehouseService->adjustStock($item, (int) $validated['quantity'], $warehouseId, $notes);
            }
            if ($projectId) {
                $movement->update(['project_id' => $projectId]);
            }
            if (filled($validated['cost_center'] ?? null)) {
                $movement->update(['cost_center' => trim($validated['cost_center'])]);
            }
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        }

        return $movement;
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $this->record($request->validateForm(self::rules(), self::MESSAGES));

        // stay: نافذة الصرف داخل صفحة أخرى تبقى في مكانها
        if ($request->boolean('stay')) {
            return back()->with('success', 'تم تسجيل الحركة بنجاح');
        }

        return redirect()->route('warehouses.movements.index')->with('success', 'تم تسجيل الحركة بنجاح');
    }

    /** عكس حركة: تُكتب حركة معاكسة (الحركة الأصلية لا تُعدَّل ولا تُحذف) ولا يمكن عكسها مرتين. */
    public function reverse(Request $request, StockMovement $movement): \Illuminate\Http\RedirectResponse
    {
        $already = StockMovement::where('reference_type', 'stock_movement')->where('reference_id', $movement->id)->exists();
        $item = $movement->item;
        if ($already || $movement->reference_type !== null || ! $item || ! in_array($movement->type, ['in', 'out', 'adjustment'], true)) {
            return back()->withErrors(['error' => 'لا يمكن عكس هذه الحركة (معكوسة مسبقاً أو غير قابلة للعكس).']);
        }

        // لو العميل رجّع جزء من الصرف ده، عكسه هيدخّل نفس الكمية المخزن مرتين
        if ($movement->type === 'out' && $movement->client_id) {
            $returns = app(\App\Services\Inventory\MaterialReturnService::class);
            $left = $returns->dispensed($movement->client_id)[$returns::key($movement->client_id, $item->name, $item->unit)]['qty'] ?? 0;
            if ($left < abs((int) $movement->quantity)) {
                return back()->withErrors(['error' => 'لا يمكن عكس الحركة: العميل رجّع من الكمية دي. عدّل المرتجع أولاً.']);
            }
        }

        $note = "عكس الحركة رقم #{$movement->id}";
        try {
            $reverse = \Illuminate\Support\Facades\DB::transaction(function () use ($movement, $item, $note) {
                $reverse = $movement->quantity > 0
                    ? $this->warehouseService->removeStock($item, $movement->quantity, $movement->warehouse_id, $note)
                    : $this->warehouseService->addStock($item, abs($movement->quantity), $movement->warehouse_id, $note);
                if ($movement->type === 'out' && $movement->client_id) {
                    app(\App\Services\Finance\InventoryPostingService::class)->reverseIssue($movement); // يرمي لو القيد تعذر عكسه
                }
                if ($movement->type === 'in') {
                    app(\App\Services\Finance\InventoryPostingService::class)->reverseManualReceipt($movement);
                }

                return $reverse;
            });
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
        $reverse->update(['reference_type' => 'stock_movement', 'reference_id' => $movement->id, 'project_id' => $movement->project_id]);
        if ($movement->reserved_consumed > 0 && $movement->client_id) {
            app(\App\Services\Inventory\ReservationService::class)->restore($item->refresh(), (int) $item->warehouse?->tenant_id, $movement->client_id, (int) $movement->reserved_consumed);
        }

        return back()->with('success', 'تم عكس الحركة بنجاح');
    }
}
