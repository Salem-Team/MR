<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Client;
use App\Models\ClientMaterialReturn;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Exports\CsvExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** صفحة تقارير المخزون: تقارير بنفس المرشحات في العرض والتصدير. */
class InventoryReportController extends Controller
{
    public const REPORTS = [
        'balances' => 'أرصدة المخزون',
        'movement' => 'حركة صنف',
        'shortage' => 'النواقص',
        'supply' => 'أوامر التوريد',
        'consumption' => 'استهلاك المشاريع',
        'assets' => 'الأصول والعهد',
        'returns' => 'المرتجعات',
        'projects' => 'حركة المشاريع',
        'review' => 'مراجعة الكميات',
    ];

    private const EXPORT_LIMIT = 10000; // shortcut: سقف صفوف التصدير، حوّله لتدفق chunked عند الحاجة لأكثر

    public function index(Request $request): InertiaResponse
    {
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);

        // بدون ?report= نعرض شبكة التقارير (hub) بدون تحميل بيانات الجدول
        if (! $request->has('report')) {
            return Inertia::render('Inventory/Reports/Index', [
                'mode' => 'hub',
                'report' => null,
                'reports' => self::REPORTS,
                'columns' => [],
                'rows' => ['data' => [], 'total' => 0, 'current_page' => 1, 'per_page' => 20],
                'filters' => $request->only(['from', 'to']),
                'options' => [
                    'warehouses' => [],
                    'items' => [],
                    'suppliers' => [],
                    'employees' => [],
                    'supplyStatuses' => [],
                    'assetStatuses' => [],
                    'returnTypes' => [],
                    'projects' => [],
                ],
                'canSeePrice' => ! $request->user()->isMoneyBlind(),
                'stats' => $this->stats($request),
                'dash' => $this->dash($request),
            ]);
        }

        $report = $this->reportKey($request);
        [$query, $cols, $map] = $this->build($report, $request);
        $page = $query->paginate($this->perPage($request, 20))->withQueryString();
        $page->setCollection($map($page->getCollection())->values());
        $tid = $request->user()->tenant_id;

        return Inertia::render('Inventory/Reports/Index', [
            'mode' => 'report',
            'report' => $report,
            'reports' => self::REPORTS,
            'columns' => collect($cols)->map(fn ($t, $k) => ['title' => $t, 'key' => $k, 'sortable' => false])->values(),
            'rows' => $page,
            'filters' => $request->only(['warehouse_id', 'search', 'low_only', 'item_id', 'from', 'to', 'status', 'supplier_id', 'assigned_to', 'project_id', 'by_project']),
            'options' => [
                'warehouses' => Warehouse::query()->orderBy('name')->get(['id', 'name']),
                'items' => $report === 'movement' ? $this->items()->orderBy('name')->limit(500)->get(['id', 'name']) : [],
                'suppliers' => $report === 'supply' ? Supplier::query()->orderBy('name')->get(['id', 'name']) : [],
                'employees' => $report === 'assets' ? User::query()->where('tenant_id', $tid)->orderBy('name')->get(['id', 'name']) : [],
                'supplyStatuses' => ['requested' => 'مطلوب', 'ordered' => 'تم الطلب', 'received' => 'تم الاستلام', 'cancelled' => 'ملغي'],
                'assetStatuses' => ['available' => 'متاح', 'assigned' => 'مسلّم', 'maintenance' => 'صيانة', 'out_of_order' => 'خارج الخدمة', 'broken' => 'تالف', 'retired' => 'مُخرج'],
                'returnTypes' => ClientMaterialReturn::TYPES,
                'projects' => in_array($report, ['projects', 'review'], true) ? StockMovementController::accessibleProjects($request->user())->orderBy('name')->get(['id', 'name']) : [],
            ],
            'canSeePrice' => ! $request->user()->isMoneyBlind(),
        ]);
    }

    /** ملخص أرقام المخزون لبطاقات الصفحة الرئيسية للتقارير. */
    private function stats(Request $request): array
    {
        $user = $request->user();
        $th = max(InventoryItem::lowStockThreshold() ?? 0, 0);
        [$since, $until] = $this->period($request);
        $items = $this->items();
        $moves = StockMovement::query()->whereIn('item_id', $this->items()->select('id'))->whereBetween('movement_date', [$since, $until]);
        $assets = Asset::query()
            ->whereHas('inventoryItem', fn ($i) => $i->where(fn ($w) => $w->whereNull('warehouse_id')->orWhereHas('warehouse')))
            ->when($user->shouldLimitAssetsToAssignedOnly(), fn ($q) => $q->where('assigned_to', $user->id));

        return [
            'items' => (clone $items)->count(),
            'units' => (int) (clone $items)->sum('quantity'),
            'value' => $user->isMoneyBlind() ? null : round((float) (clone $items)->sum(\DB::raw('purchase_price * quantity')), 2),
            'low' => (clone $items)->whereRaw('(quantity - COALESCE(reserved_quantity, 0)) <= ?', [$th])->count(),
            'moves_30d' => (clone $moves)->count(),
            'in_30d' => (int) (clone $moves)->where('type', StockMovement::TYPE_IN)->sum(\DB::raw('ABS(quantity)')),
            'out_30d' => (int) (clone $moves)->where('type', StockMovement::TYPE_OUT)->sum(\DB::raw('ABS(quantity)')),
            'supply_open' => SupplyOrder::query()->whereIn('status', ['requested', 'ordered'])->count(),
            'supply_total' => SupplyOrder::query()->count(),
            'assets' => (clone $assets)->count(),
            'assets_assigned' => (clone $assets)->where('status', 'assigned')->count(),
            'suppliers' => Supplier::query()->count(),
        ];
    }

    /** فترة اللوحة: المختارة، وإلا آخر 30 يوماً. @return array{0: Carbon, 1: Carbon} */
    private function period(Request $request): array
    {
        $to = $request->filled('to') ? Carbon::parse($request->to)->endOfDay() : now();
        $from = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : $to->copy()->subDays(30)->startOfDay();

        return [$from, $to];
    }

    /** بيانات لوحة التقارير: توزيع الفئات، قيمة آخر 6 شهور، أكثر الأصناف حركة، آخر الحركات، والمقارنة بالشهر السابق. */
    private function dash(Request $request): array
    {
        $blind = (bool) $request->user()->isMoneyBlind();
        $val = $blind ? 'quantity' : 'purchase_price * quantity';
        $labels = StockMovement::typeLabels();

        $cats = $this->items()->selectRaw("COALESCE(NULLIF(category, ''), 'أخرى') as cat, SUM($val) as v")
            ->groupBy('cat')->orderByDesc('v')->get();
        $total = (float) $cats->sum('v');
        $top = $cats->take(4)->map(fn ($c) => ['name' => $c->cat, 'value' => (float) $c->v])->values();
        $rest = $total - (float) $top->sum('value');
        if ($rest > 0) {
            $top->push(['name' => 'أخرى', 'value' => $rest]);
        }
        $categories = $top->map(fn ($c) => $c + ['pct' => $total > 0 ? round($c['value'] / $total * 100) : 0])->all();

        // قيمة نهاية كل شهر = القيمة الحالية ناقص أثر الحركات اللاحقة (new - previous). shortcut: يُجمَّع في PHP، حوّله لـ SQL إن كبرت الحركات.
        [$since, $until] = $this->period($request);
        $endMonth = $until->copy()->startOfMonth();
        $start = $endMonth->copy()->subMonths(5);
        $delta = [];
        StockMovement::query()->join('inventory_items as ii', 'ii.id', '=', 'stock_movements.item_id')
            ->where('movement_date', '>=', $start)->whereIn('item_id', $this->items()->select('id'))
            ->get(['movement_date', 'new_quantity', 'previous_quantity', 'ii.purchase_price as price'])
            ->each(function ($m) use (&$delta, $blind) {
                $k = Carbon::parse($m->movement_date)->format('Y-m');
                $delta[$k] = ($delta[$k] ?? 0) + ((int) $m->new_quantity - (int) $m->previous_quantity) * ($blind ? 1 : (float) $m->price);
            });
        $running = (float) $total;
        $months = [];
        // نبدأ من الشهر الحالي ونرجع، ونعرض الستة المنتهية بنهاية الفترة
        for ($m = now()->startOfMonth(); $m >= $start; $m = $m->copy()->subMonth()) {
            if ($m <= $endMonth) {
                $months[] = ['label' => $m->translatedFormat('F'), 'value' => round(max($running, 0)), 'from' => $m->toDateString(), 'to' => $m->copy()->endOfMonth()->toDateString()];
            }
            $running -= $delta[$m->format('Y-m')] ?? 0;
        }

        $mostMoved = StockMovement::query()->whereIn('item_id', $this->items()->select('id'))->whereBetween('movement_date', [$since, $until])
            ->selectRaw('item_id, COUNT(*) as c')->groupBy('item_id')->orderByDesc('c')->limit(4)->get();
        $its = InventoryItem::query()->whereIn('id', $mostMoved->pluck('item_id'))->get(['id', 'name', 'image'])->keyBy('id');
        $mostMovedOut = $mostMoved->map(fn ($r) => ['id' => $r->item_id, 'name' => $its[$r->item_id]->name ?? '-', 'image' => $its[$r->item_id]->image ?? null, 'count' => (int) $r->c])->all();

        $latest = StockMovement::query()->with(['item' => fn ($q) => $q->withTrashed()->select('id', 'name'), 'warehouse:id,name', 'client:id,name', 'user:id,name'])
            ->whereIn('item_id', $this->items()->select('id'))
            ->when($request->filled('from') || $request->filled('to'), fn ($q) => $q->whereBetween('movement_date', [$since, $until]))
            ->orderByDesc('movement_date')->orderByDesc('id')->limit(5)->get()
            ->map(fn (StockMovement $m) => ['id' => $m->id, 'item_id' => $m->item_id, 'date' => $m->movement_date?->format('Y/m/d H:i'), 'type' => $m->type, 'type_label' => $labels[$m->type] ?? $m->type,
                'item' => $m->item?->name, 'qty' => abs((int) $m->quantity), 'warehouse' => $m->warehouse?->name, 'project' => $m->client?->name, 'user' => $m->user?->name])->all();

        $prevStart = $since->copy()->subSeconds((int) $since->diffInSeconds($until, true));
        $cur = StockMovement::query()->whereIn('item_id', $this->items()->select('id'))->whereBetween('movement_date', [$since, $until])->count();
        $prev = StockMovement::query()->whereIn('item_id', $this->items()->select('id'))->where('movement_date', '>=', $prevStart)->where('movement_date', '<', $since)->count();

        return [
            'warehouses' => Warehouse::query()->count(),
            'categories' => $categories,
            'months' => array_reverse($months),
            'most_moved' => $mostMovedOut,
            'latest' => $latest,
            'moves_trend' => $prev > 0 ? round(($cur - $prev) / $prev * 100) : null,
        ];
    }

    public function export(Request $request)
    {
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $report = $this->reportKey($request);
        [$query, $cols, $map] = $this->build($report, $request);
        $rows = $map($query->limit(self::EXPORT_LIMIT)->get())->map(fn ($r) => array_map(fn ($k) => $r[$k] ?? '', array_keys($cols)))->all();

        return CsvExporter::downloadResponse("inventory-{$report}-".now()->format('Ymd').'.csv', CsvExporter::build(array_values($cols), $rows));
    }

    private function reportKey(Request $request): string
    {
        $r = (string) $request->query('report', 'balances');

        return isset(self::REPORTS[$r]) ? $r : 'balances';
    }

    /** أصناف المستأجر الحالي: عبر مخزنه (النموذج بلا نطاق مستأجر)، والأصناف بلا مخزن تبقى عامة. */
    private function items(): Builder
    {
        return InventoryItem::query()->where(fn ($q) => $q->whereNull('warehouse_id')->orWhereHas('warehouse'));
    }

    /** @return array{0: Builder, 1: array<string,string>, 2: \Closure(Collection): Collection} */
    private function build(string $report, Request $request): array
    {
        return match ($report) {
            'balances', 'shortage' => $this->balances($request, $report === 'shortage'),
            'movement' => $this->movement($request),
            'supply' => $this->supply($request),
            'consumption' => $this->consumption($request),
            'assets' => $this->assets($request),
            'returns' => $this->returns($request),
            'projects' => $this->projects($request),
            'review' => $this->review($request),
        };
    }

    private function balances(Request $request, bool $shortage): array
    {
        $blind = (bool) $request->user()->isMoneyBlind();
        $th = InventoryItem::lowStockThreshold();
        $q = $this->items()->with('warehouse:id,name')
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', (int) $request->warehouse_id))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$request->search.'%')->orWhere('category', 'like', '%'.$request->search.'%')))
            ->orderBy('name');
        if ($shortage || $request->boolean('low_only')) {
            $q->whereRaw('(quantity - COALESCE(reserved_quantity, 0)) <= ?', [max($th ?? 0, 0)]);
        }
        $cols = ['name' => 'الصنف', 'warehouse' => 'المخزن', 'quantity' => 'الكمية', 'reserved' => 'المحجوز', 'available' => 'المتاح', 'unit' => 'الوحدة', 'min_level' => 'الحد الأدنى'];
        if ($shortage) {
            $cols['needed'] = 'المطلوب توفيره';
        }
        if (! $blind && ! $shortage) {
            $cols['value'] = 'القيمة';
        }
        $map = fn (Collection $c) => $c->map(function (InventoryItem $i) use ($th, $shortage, $blind) {
            $avail = (int) $i->quantity - (int) $i->reserved_quantity;
            $row = ['id' => $i->id, 'name' => $i->name, 'warehouse' => $i->warehouse?->name, 'quantity' => (int) $i->quantity, 'reserved' => (int) $i->reserved_quantity,
                'available' => $avail, 'unit' => $i->unit, 'min_level' => $th];
            if ($shortage) {
                $row['needed'] = max(($th ?? 0) - $avail, 0);
            } elseif (! $blind) {
                $row['value'] = round((float) $i->purchase_price * (int) $i->quantity, 2);
            }

            return $row;
        });

        return [$q, $cols, $map];
    }

    private function movement(Request $request): array
    {
        $q = StockMovement::query()->with(['warehouse:id,name', 'client:id,name'])
            ->where('item_id', $request->filled('item_id') ? (int) $request->item_id : 0)
            ->whereIn('item_id', $this->items()->select('id'))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('movement_date', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('movement_date', '<=', $request->to))
            ->orderByDesc('movement_date')->orderByDesc('id');
        $cols = ['number' => 'الرقم', 'date' => 'التاريخ', 'type' => 'النوع', 'quantity' => 'الكمية', 'warehouse' => 'المخزن', 'client' => 'العميل', 'notes' => 'ملاحظة', 'balance' => 'الرصيد بعد'];
        $labels = StockMovement::typeLabels();
        $map = fn (Collection $c) => $c->map(fn (StockMovement $m) => ['id' => $m->id, 'number' => $m->number, 'date' => $m->movement_date?->format('Y-m-d H:i'),
            'type' => $labels[$m->type] ?? $m->type, 'quantity' => $m->quantity, 'warehouse' => $m->warehouse?->name, 'client' => $m->client?->name, 'notes' => $m->notes, 'balance' => $m->new_quantity]);

        return [$q, $cols, $map];
    }

    private function supply(Request $request): array
    {
        $q = SupplyOrder::query()->with(['client:id,name', 'supplier:id,name'])->withCount('materials')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', (int) $request->supplier_id))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('requested_at', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('requested_at', '<=', $request->to))
            ->orderByDesc('requested_at')->orderByDesc('id');
        $cols = ['number' => 'الرقم', 'status' => 'الحالة', 'client' => 'العميل', 'supplier' => 'المورد', 'requested_at' => 'تاريخ الطلب', 'received_at' => 'تاريخ الاستلام', 'items_count' => 'عدد البنود'];
        $st = ['requested' => 'مطلوب', 'ordered' => 'تم الطلب', 'received' => 'تم الاستلام', 'cancelled' => 'ملغي'];
        $map = fn (Collection $c) => $c->map(fn (SupplyOrder $o) => ['id' => $o->id, 'number' => $o->number, 'status' => $st[$o->status] ?? $o->status, 'client' => $o->client?->name, 'supplier' => $o->supplier?->name,
            'requested_at' => $o->requested_at?->format('Y-m-d'), 'received_at' => $o->received_at?->format('Y-m-d'), 'items_count' => $o->materials_count]);

        return [$q, $cols, $map];
    }

    private function consumption(Request $request): array
    {
        // الصرف المعكوس وحركات العكس ليست استهلاكاً.
        $q = StockMovement::query()->where('type', StockMovement::TYPE_OUT)
            ->where(fn ($w) => $w->whereNull('reference_type')->orWhere('reference_type', '!=', 'stock_movement'))
            ->whereNotExists(fn ($s) => $s->from('stock_movements as r')->where('r.reference_type', 'stock_movement')->whereColumn('r.reference_id', 'stock_movements.id'))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('movement_date', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('movement_date', '<=', $request->to))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', (int) $request->warehouse_id))
            ->selectRaw('client_id, item_id, SUM(ABS(quantity)) as total_qty, COUNT(*) as moves')
            ->groupBy('client_id', 'item_id')->orderBy('client_id')->orderBy('item_id');
        $cols = ['client' => 'المشروع/العميل', 'item' => 'الصنف', 'total_qty' => 'الكمية المصروفة', 'moves' => 'عدد الحركات'];
        $map = function (Collection $c) {
            $clients = Client::query()->whereIn('id', $c->pluck('client_id')->filter())->pluck('name', 'id');
            $items = InventoryItem::query()->whereIn('id', $c->pluck('item_id'))->pluck('name', 'id');

            return $c->map(fn ($m) => ['client' => $clients[$m->client_id] ?? 'بدون عميل', 'item' => $items[$m->item_id] ?? '-', 'total_qty' => (int) $m->total_qty, 'moves' => (int) $m->moves]);
        };

        return [$q, $cols, $map];
    }

    private function returns(Request $request): array
    {
        $types = ClientMaterialReturn::TYPES;
        $q = ClientMaterialReturn::query()->with(['client:id,name', 'warehouse:id,name', 'user:id,name'])
            ->when(isset($types[$request->status]), fn ($q) => $q->where('type', $request->status))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', (int) $request->warehouse_id))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->to))
            ->orderByDesc('id');
        $cols = ['date' => 'التاريخ', 'client' => 'العميل', 'item' => 'الخامة', 'quantity' => 'الكمية', 'unit' => 'الوحدة', 'type' => 'النوع', 'warehouse' => 'المخزن', 'user' => 'المستخدم', 'note' => 'ملاحظة'];
        $map = fn (Collection $c) => $c->map(fn (ClientMaterialReturn $r) => ['id' => $r->id, 'date' => $r->created_at?->format('Y-m-d'), 'client' => $r->client?->name, 'item' => $r->name,
            'quantity' => $r->quantity, 'unit' => $r->unit, 'type' => $types[$r->type] ?? $r->type, 'warehouse' => $r->warehouse?->name, 'user' => $r->user?->name, 'note' => $r->note]);

        return [$q, $cols, $map];
    }

    /** تتبع المخزون بالمشروع: استلام التوريد والصرف والمرتجع وعكسها. */
    private function projects(Request $request): array
    {
        $q = StockMovement::query()->with(['item' => fn ($q) => $q->withTrashed(), 'warehouse:id,name', 'project:id,name'])
            ->whereIn('project_id', StockMovementController::accessibleProjects($request->user())->select('projects.id'))
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', (int) $request->project_id))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('movement_date', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('movement_date', '<=', $request->to))
            ->orderByDesc('movement_date')->orderByDesc('id');
        $cols = ['number' => 'الرقم', 'date' => 'التاريخ', 'project' => 'المشروع', 'type' => 'العملية', 'item' => 'الصنف', 'quantity' => 'الكمية', 'warehouse' => 'المخزن', 'notes' => 'ملاحظة'];
        $labels = StockMovement::typeLabels();
        $kinds = [SupplyOrder::class => 'استلام توريد', ClientMaterialReturn::class => 'مرتجع', 'stock_movement' => 'عكس حركة'];
        $map = fn (Collection $c) => $c->map(fn (StockMovement $m) => ['id' => $m->id, 'number' => $m->number, 'date' => $m->movement_date?->format('Y-m-d H:i'),
            'project' => $m->project?->name, 'type' => $kinds[$m->reference_type] ?? $labels[$m->type] ?? $m->type, 'item' => $m->item?->name,
            'quantity' => abs((int) $m->quantity), 'warehouse' => $m->warehouse?->name, 'notes' => $m->notes]);

        return [$q, $cols, $map];
    }

    /**
     * مراجعة الكميات لكل صنف (كل مخازنه)، أو لكل صنف ومشروع. من حركات المخزون:
     * الوارد = حركة موجبة، المنصرف = حركة سالبة، المرتجع = صافي حركات المرتجع (بعد تعديلاته).
     * التحويلات والحركة المعكوسة وعكسها لا تُحتسب.
     */
    private function review(Request $request): array
    {
        $byProject = $request->boolean('by_project') || $request->filled('project_id');
        $return = ClientMaterialReturn::class;
        $moves = StockMovement::query()->notReversed()
            ->where(fn ($w) => $w->whereNull('reference_type')->orWhere('reference_type', '!=', 'stock_movement'))
            ->where('type', '!=', StockMovement::TYPE_TRANSFER)
            ->when($request->filled('from'), fn ($q) => $q->whereDate('movement_date', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('movement_date', '<=', $request->to))
            ->when($byProject, fn ($q) => $q
                ->whereIn('project_id', StockMovementController::accessibleProjects($request->user())->select('projects.id'))
                ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', (int) $request->project_id))
                ->select('project_id')->groupBy('project_id'))
            ->addSelect('item_id')->groupBy('item_id')
            ->selectRaw("SUM(CASE WHEN COALESCE(reference_type, '') <> ? AND quantity > 0 THEN quantity ELSE 0 END) as received", [$return])
            ->selectRaw("SUM(CASE WHEN COALESCE(reference_type, '') <> ? AND quantity < 0 THEN -quantity ELSE 0 END) as issued", [$return])
            ->selectRaw('SUM(CASE WHEN reference_type = ? THEN quantity ELSE 0 END) as returned', [$return]);

        $q = $this->items()->withTrashed()
            ->{$byProject ? 'joinSub' : 'leftJoinSub'}($moves, 'm', 'm.item_id', '=', 'inventory_items.id')
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$request->search.'%')->orWhere('category', 'like', '%'.$request->search.'%')))
            ->selectRaw('MIN(inventory_items.id) as id, name, category, unit, COALESCE(SUM(m.received), 0) as received, COALESCE(SUM(m.issued), 0) as issued, COALESCE(SUM(m.returned), 0) as returned')
            ->selectRaw('SUM(CASE WHEN inventory_items.deleted_at IS NULL THEN quantity ELSE 0 END) as balance')
            ->groupBy('name', 'category', 'unit');
        if ($byProject) {
            $q->addSelect('m.project_id')->groupBy('m.project_id')->orderBy('m.project_id');
        } else {
            // صنف محذوف بلا أي حركة لا يظهر
            $q->havingRaw('MIN(CASE WHEN inventory_items.deleted_at IS NULL THEN 0 ELSE 1 END) = 0 OR COUNT(m.item_id) > 0');
        }
        $q->orderBy('name');

        $cols = $byProject
            ? ['project' => 'المشروع', 'name' => 'الصنف', 'unit' => 'الوحدة', 'received' => 'المستلم للمشروع', 'issued' => 'المنصرف للمشروع', 'returned' => 'المرتجع من المشروع', 'remaining' => 'المتبقي من المستلم (السالب = صرف من المخزون العام)']
            : ['name' => 'الصنف', 'unit' => 'الوحدة', 'received' => 'الوارد', 'issued' => 'المنصرف', 'returned' => 'المرتجع', 'balance' => 'الرصيد الحالي'];
        $map = function (Collection $c) use ($byProject) {
            $projects = $byProject ? Project::withTrashed()->whereIn('id', $c->pluck('project_id'))->pluck('name', 'id') : collect();

            return $c->map(fn ($r) => ['id' => $r->project_id.'-'.$r->id, 'project' => $projects[$r->project_id] ?? null, 'name' => $r->name, 'unit' => $r->unit,
                'received' => (int) $r->received, 'issued' => (int) $r->issued, 'returned' => (int) $r->returned, 'balance' => (int) $r->balance,
                'remaining' => (int) $r->received - ((int) $r->issued - (int) $r->returned)]);
        };

        return [$q, $cols, $map];
    }

    private function assets(Request $request): array
    {
        $user = $request->user();
        $q = Asset::query()->with(['inventoryItem:id,name', 'assignedUser:id,name'])
            ->whereHas('inventoryItem', fn ($i) => $i->where(fn ($w) => $w->whereNull('warehouse_id')->orWhereHas('warehouse')))
            ->when($user->shouldLimitAssetsToAssignedOnly(), fn ($q) => $q->where('assigned_to', $user->id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('assigned_to'), fn ($q) => $q->where('assigned_to', (int) $request->assigned_to))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('assigned_at', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('assigned_at', '<=', $request->to))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('asset_tag', 'like', '%'.$request->search.'%')->orWhere('serial_number', 'like', '%'.$request->search.'%')))
            ->orderByDesc('id');
        $cols = ['asset_tag' => 'الكود', 'item' => 'الصنف', 'serial_number' => 'الرقم التسلسلي', 'status' => 'الحالة', 'employee' => 'الموظف', 'assigned_at' => 'تاريخ التسليم', 'location' => 'الموقع'];
        $map = fn (Collection $c) => $c->map(fn (Asset $a) => ['id' => $a->id, 'asset_tag' => $a->asset_tag, 'item' => $a->inventoryItem?->name, 'serial_number' => $a->serial_number, 'status' => $a->status,
            'employee' => $a->assignedUser?->name, 'assigned_at' => $a->assigned_at?->format('Y-m-d'), 'location' => $a->location]);

        return [$q, $cols, $map];
    }
}
