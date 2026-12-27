<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\DamageRecord;
use App\Models\InventoryItem;
use App\Services\Inventory\DamageRecordService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DamageRecordController extends Controller
{
    public function __construct(
        protected DamageRecordService $damageService
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $query = DamageRecord::with(['item:id,name,category,quantity', 'warehouse:id,name', 'project:id,name', 'user:id,name', 'approvedByUser:id,name'])
            ->orderByDesc('created_at');

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->item_id);
        }
        if ($request->filled('reason')) {
            $query->where('reason', $request->reason);
        }
        if ($request->filled('pending') && $request->pending === '1') {
            $query->where('requires_approval', true)->whereNull('approved_at');
        }

        $records = $query->paginate($this->perPage($request, 20))
            ->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'quantity' => $r->quantity,
                'reason' => $r->reason,
                'reason_label' => DamageRecord::reasonLabels()[$r->reason] ?? $r->reason,
                'notes' => $r->notes,
                'project' => $r->project?->name,
                'requires_approval' => $r->requires_approval,
                'approved_at' => $r->approved_at?->format('Y-m-d H:i'),
                'created_at' => $r->created_at?->format('Y-m-d H:i'),
                'item' => $r->item ? ['id' => $r->item->id, 'name' => $r->item->name, 'category' => $r->item->category] : null,
                'warehouse' => $r->warehouse ? ['id' => $r->warehouse->id, 'name' => $r->warehouse->name] : null,
                'user' => $r->user ? ['name' => $r->user->name] : null,
                'approved_by' => $r->approvedByUser ? ['name' => $r->approvedByUser->name] : null,
            ]);

        return Inertia::render('Warehouses/DamageRecords', [
            'records' => $records,
            'reasonLabels' => DamageRecord::reasonLabels(),
            'filters' => $request->only(['item_id', 'reason', 'pending']),
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        $items = InventoryItem::where('quantity', '>', 0)->orderBy('name')->get(['id', 'name', 'category', 'quantity', 'reserved_quantity', 'warehouse_id']);
        $items->load('warehouse:id,name');
        $warehouses = Cache::remember('warehouses_active_list', 300, fn () => \App\Models\Warehouse::active()->orderBy('name')->get(['id', 'name', 'code']));

        return Inertia::render('Warehouses/DamageRecordCreate', [
            'items' => $items,
            'warehouses' => $warehouses,
            'reasonLabels' => DamageRecord::reasonLabels(),
            'projects' => StockMovementController::accessibleProjects($request->user())->whereNotNull('client_id')->with('client:id,name,company')->orderBy('name')->get(['id', 'name', 'client_id'])
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'client' => $p->client?->company ?: $p->client?->name]),
            'selectedItemId' => $request->input('item_id'),
        ]);
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validateForm([
            'item_id' => 'required|exists:inventory_items,id',
            'quantity' => 'required|integer|min:1',
            'reason' => 'required|in:damage,expired,lost,other',
            'notes' => 'nullable|string',
            'warehouse_id' => 'nullable|exists:warehouses,id,deleted_at,NULL',
            'requires_approval' => 'boolean',
            'responsible' => 'nullable|in:store,client',
            'project_id' => ['exclude_unless:responsible,client', 'required', 'integer', fn ($a, $v, $fail) => StockMovementController::accessibleProjects($request->user())->whereNotNull('client_id')->whereKey($v)->exists() ?: $fail('المشروع غير متاح.')],
        ], ['project_id.required' => 'اختر مشروع العميل المسؤول عن التلف.']);

        $item = InventoryItem::findOrFail($validated['item_id']);
        try {
            $this->damageService->recordDamage(
                $item,
                (int) $validated['quantity'],
                $validated['reason'],
                $validated['notes'] ?? null,
                $validated['warehouse_id'] ?? null,
                $request->boolean('requires_approval'),
                isset($validated['project_id']) ? (int) $validated['project_id'] : null
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['error' => $e->getMessage()])->withInput();
        }

        return redirect()->route('warehouses.damage.index')->with('success', 'تم تسجيل التالف بنجاح');
    }

    public function approve(DamageRecord $damage): \Illuminate\Http\RedirectResponse
    {
        try {
            $this->damageService->approve($damage);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'تم اعتماد السجل وخصم الكمية من المخزون');
    }
}
