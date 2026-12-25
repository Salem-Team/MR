<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\Warehouse;
use App\Services\Inventory\StockCountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** الجرد السنوي: جلسة لمخزن، كمية فعلية لكل صنف، ثم اعتماد يرحّل التسويات. */
class StockCountController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('Inventory/StockCounts/Index', [
            'counts' => StockCount::query()->with('warehouse:id,name')->withCount('lines')->latest('id')->limit(200)->get()
                ->map(fn (StockCount $c) => [
                    'id' => $c->id, 'warehouse' => $c->warehouse?->name, 'count_date' => $c->count_date->toDateString(),
                    'status' => $c->status, 'lines_count' => $c->lines_count, 'notes' => $c->notes,
                ]),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validateForm([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $request->user()->tenant_id)->whereNull('deleted_at')],
            'count_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
        ]);
        if (StockCount::query()->where('warehouse_id', $data['warehouse_id'])->where('status', 'draft')->exists()) {
            throw ValidationException::withMessages(['warehouse_id' => 'يوجد جرد مفتوح لهذا المخزن']);
        }
        $items = InventoryItem::query()->where('warehouse_id', $data['warehouse_id'])->get(['id', 'quantity']);
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['warehouse_id' => 'لا توجد أصناف في هذا المخزن']);
        }
        $count = DB::transaction(function () use ($data, $items, $request) {
            $count = StockCount::create($data + ['tenant_id' => $request->user()->tenant_id, 'created_by' => $request->user()->id]);
            $count->lines()->createMany($items->map(fn ($i) => ['item_id' => $i->id, 'system_qty' => $i->quantity])->all());

            return $count;
        });

        return redirect()->route('inventory.counts.show', $count)->with('success', 'تم فتح الجرد');
    }

    public function show(StockCount $stockCount): InertiaResponse
    {
        return Inertia::render('Inventory/StockCounts/Show', [
            'count' => [
                'id' => $stockCount->id, 'warehouse' => $stockCount->warehouse?->name, 'count_date' => $stockCount->count_date->toDateString(),
                'status' => $stockCount->status, 'notes' => $stockCount->notes,
            ],
            'lines' => $stockCount->lines()->with('item:id,name,unit')->get()->map(fn (StockCountLine $l) => [
                'id' => $l->id, 'item' => $l->item?->name, 'unit' => $l->item?->unit, 'system_qty' => $l->system_qty, 'counted_qty' => $l->counted_qty,
            ]),
        ]);
    }

    public function update(Request $request, StockCount $stockCount)
    {
        $data = $request->validateForm([
            'lines' => 'required|array',
            'lines.*.id' => 'required|integer',
            'lines.*.counted_qty' => 'nullable|integer|min:0',
        ]);
        abort_unless($stockCount->status === 'draft', 422, 'الجرد معتمد ولا يمكن تعديله');
        foreach ($data['lines'] as $line) {
            $stockCount->lines()->whereKey($line['id'])->update(['counted_qty' => $line['counted_qty'] ?? null]);
        }

        return back()->with('success', 'تم حفظ الكميات');
    }

    public function approve(StockCount $stockCount, StockCountService $service)
    {
        try {
            $service->approve($stockCount);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['count' => $e->getMessage()]);
        }

        return back()->with('success', 'تم اعتماد الجرد وترحيل التسويات');
    }
}
