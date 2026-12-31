<?php

namespace App\Http\Controllers\Inventory;

use App\Exports\SimpleTableExport;
use App\Http\Controllers\Concerns\ImportsSheet;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Client;
use App\Models\ClientMaterialReturn;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\MaterialReturnService;
use App\Services\Inventory\WarehouseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

/**
 * تصدير/استيراد Excel لصفحات المخزون. الاستيراد يمر على نفس قواعد وخدمات الإدخال اليدوي.
 * أعمدة الأصناف والمخازن والموردين والأصول: التصدير = النموذج (يُعدَّل ويُعاد استيراده)، والخانة الفارغة لا تمسح قيمة مسجلة.
 */
class SheetController extends Controller
{
    use ImportsSheet;

    /** عمود السعر آخر عمود: يختفي من تصدير ونموذج الأدوار العمياء مالياً، وتعبئته مرفوضة. */
    private const ITEM_COLS = [
        'code' => 'الكود', 'name' => 'الصنف', 'category' => 'الفئة', 'unit' => 'الوحدة', 'warehouse' => 'المخزن', 'quantity' => 'الكمية',
        'brand' => 'الماركة', 'model' => 'الموديل', 'description' => 'الوصف', 'depreciation_rate' => 'نسبة الإهلاك', 'purchase_price' => 'سعر الشراء',
    ];

    private const WAREHOUSE_COLS = [
        'code' => 'الكود', 'name' => 'اسم المخزن', 'type' => 'النوع', 'location' => 'الموقع', 'capacity' => 'السعة',
        'client' => 'العميل', 'description' => 'الوصف', 'is_active' => 'نشط',
    ];

    private const SUPPLIER_COLS = [
        'name' => 'اسم المورد', 'phone' => 'الهاتف', 'email' => 'البريد', 'contact_person' => 'مسؤول التواصل',
        'category' => 'الفئة', 'address' => 'العنوان', 'notes' => 'ملاحظات', 'status' => 'الحالة',
    ];

    private const ASSET_COLS = [
        'asset_tag' => 'كود الأصل', 'item' => 'الصنف', 'warehouse' => 'المخزن', 'serial_number' => 'الرقم التسلسلي', 'condition' => 'حالة الأصل',
        'status' => 'الوضع', 'assigned_to' => 'المستلم (البريد أو الاسم)', 'location' => 'الموقع', 'notes' => 'ملاحظات',
    ];

    private const MOVEMENT_COLS = [
        'item' => 'الصنف (كود أو اسم)', 'warehouse' => 'المخزن', 'type' => 'النوع', 'quantity' => 'الكمية',
        'client' => 'العميل', 'notes' => 'ملاحظات', 'cost_center' => 'مركز التكلفة',
    ];

    private const RETURN_COLS = [
        'client' => 'العميل', 'name' => 'الخامة', 'unit' => 'الوحدة', 'type' => 'النوع',
        'quantity' => 'الكمية', 'warehouse' => 'المخزن', 'note' => 'ملاحظة',
    ];

    private const SUPPLIER_STATUS = ['active' => 'نشط', 'inactive' => 'غير نشط'];

    private const CONDITIONS = ['new' => 'جديد', 'good' => 'جيد', 'fair' => 'مقبول', 'damaged' => 'تالف', 'retired' => 'متقاعد'];

    private const ASSET_STATUS = ['available' => 'نشط', 'assigned' => 'معهود', 'maintenance' => 'صيانة', 'out_of_order' => 'متعطل', 'broken' => 'تالف', 'retired' => 'متقاعد'];

    private const YES_NO = ['1' => 'نعم', '0' => 'لا'];

    // ───── الأصناف ─────

    public function itemsExport(Request $request)
    {
        $rows = $this->items()->with('warehouse:id,name')->orderBy('name')->orderBy('id')->get()->map(fn (InventoryItem $i) => [
            $i->asset_tag ?: sprintf('IT-%05d', $i->id), $i->name, $i->category, $i->unit, $i->warehouse?->name, (int) $i->quantity,
            $i->brand, $i->model, $i->description, $i->depreciation_rate, $i->purchase_price,
        ])->all();

        return $this->download($this->itemCols($request), $rows, 'items', 'الأصناف');
    }

    public function itemsTemplate(Request $request)
    {
        return $this->download($this->itemCols($request), [['', 'جبس', 'خامات', 'م2', 'اسم المخزن', 10, '', '', '', '', 50]], 'items-template', 'الأصناف');
    }

    public function itemsImport(Request $request, WarehouseService $service)
    {
        $rules = InventoryController::itemRules($request);

        return $this->import($request, self::ITEM_COLS, $this->itemCols($request), function (array $d) use ($request, $rules, $service) {
            $code = Arr::pull($d, 'code');
            $warehouseName = Arr::pull($d, 'warehouse');
            $warehouse = $warehouseName === null ? null : $this->warehouse($warehouseName);
            $matches = $this->findItems($code, $d['name'] ?? null, $warehouse?->id);
            // نفس مطابقة createItem: اختلاف الهمزة أو المسافات ليس صنفاً جديداً تُضاف كميته
            if ($matches->isEmpty() && isset($d['name'], $d['category'])) {
                $matches = $service->matchingRows($d)->when($warehouse, fn ($rows) => $rows->where('warehouse_id', $warehouse->id))->values()->toBase();
                if ($matches->isNotEmpty()) {
                    unset($d['name'], $d['category'], $d['unit']); // تبقى الكتابة المسجلة
                }
            }

            if ($matches->isNotEmpty()) {
                $this->mustBeUnique($matches, 'أكثر من صنف بنفس الاسم، حدد الكود أو المخزن');
                $this->mustEdit($request, 'warehouses.items.edit');
                unset($d['quantity']); // كمية الصنف الموجود لا تتغير إلا بحركة مخزون
                $data = $this->check($d, Arr::only($rules, array_keys($d)));
                $item = $matches->first();
                if ($warehouse && $item->warehouse_id === null) {
                    $data['warehouse_id'] = $this->activeOnly($warehouse)->id;
                }
                $item->update($data);

                return;
            }

            $data = $this->check($d + ['quantity' => 0], $rules);
            if ($code !== null && ! preg_match('/^IT-\d+$/i', $code)) {
                $data['asset_tag'] = $code;
            }
            $service->createItem($data, [['warehouse_id' => $warehouse ? $this->activeOnly($warehouse)->id : null, 'quantity' => $data['quantity']]]);
        });
    }

    // ───── المخازن ─────

    public function warehousesExport()
    {
        $rows = Warehouse::query()->with('client:id,name')->orderBy('name')->get()->map(fn (Warehouse $w) => [
            $w->code, $w->name, Warehouse::TYPES[$w->type] ?? $w->type, $w->location, $w->capacity, $w->client?->name, $w->description, self::YES_NO[(int) $w->is_active],
        ])->all();

        return $this->download(self::WAREHOUSE_COLS, $rows, 'warehouses', 'المخازن');
    }

    public function warehousesTemplate()
    {
        return $this->download(self::WAREHOUSE_COLS, [['WH-01', 'المخزن الرئيسي', 'رئيسي', '', '', '', '', 'نعم']], 'warehouses-template', 'المخازن');
    }

    public function warehousesImport(Request $request)
    {
        return $this->import($request, self::WAREHOUSE_COLS, self::WAREHOUSE_COLS, function (array $d) use ($request) {
            if (isset($d['type'])) {
                $d['type'] = $this->key(Warehouse::TYPES, $d['type']);
            }
            if (isset($d['is_active'])) {
                $d['is_active'] = $this->key(self::YES_NO, $d['is_active']);
            }
            if (($client = Arr::pull($d, 'client')) !== null) {
                $d['client_id'] = $this->clientId($client);
            }

            $matches = isset($d['code']) ? Warehouse::query()->where('code', $d['code'])->get() : collect();
            if ($matches->isEmpty() && isset($d['name'])) {
                $matches = Warehouse::query()->where('name', $d['name'])->get();
            }

            if ($matches->isNotEmpty()) {
                $this->mustBeUnique($matches, 'أكثر من مخزن بنفس الاسم، حدد الكود');
                $this->mustEdit($request, 'warehouses.main.edit');
                $warehouse = $matches->first();
                $warehouse->update($this->check($d, Arr::only(WarehouseController::rules($warehouse->id), array_keys($d)), WarehouseController::MESSAGES));
            } else {
                Warehouse::create($this->check($d + ['is_active' => true], WarehouseController::rules(), WarehouseController::MESSAGES));
            }
        });
    }

    // ───── الموردون ─────

    public function suppliersExport(Request $request)
    {
        $rows = Supplier::query()->orderBy('name')
            ->when($request->filled('ids'), fn ($q) => $q->whereKey(array_map('intval', explode(',', (string) $request->query('ids')))))
            ->get()->map(fn (Supplier $s) => [
            $s->name, $s->phone, $s->email, $s->contact_person, $s->category, $s->address, $s->notes, self::SUPPLIER_STATUS[$s->status] ?? $s->status,
        ])->all();

        return $this->download(self::SUPPLIER_COLS, $rows, 'suppliers', 'الموردون');
    }

    public function suppliersTemplate()
    {
        return $this->download(self::SUPPLIER_COLS, [['اسم المورد', '01000000000', '', '', '', '', '', 'نشط']], 'suppliers-template', 'الموردون');
    }

    public function suppliersImport(Request $request)
    {
        return $this->import($request, self::SUPPLIER_COLS, self::SUPPLIER_COLS, function (array $d) use ($request) {
            if (isset($d['status'])) {
                $d['status'] = $this->key(self::SUPPLIER_STATUS, $d['status']);
            }
            $matches = isset($d['name']) ? Supplier::query()->where('name', $d['name'])->get() : collect();

            if ($matches->isNotEmpty()) {
                $this->mustBeUnique($matches, 'أكثر من مورد بنفس الاسم');
                $this->mustEdit($request, 'warehouses.suppliers.edit');
                $matches->first()->update($this->check($d, Arr::only(SupplierController::rules(), array_keys($d))));
            } else {
                Supplier::create($this->check($d + ['status' => 'active'], SupplierController::rules()));
            }
        });
    }

    // ───── الأصول ─────

    public function assetsExport(Request $request)
    {
        $rows = $this->assets($request->user())->with(['inventoryItem.warehouse:id,name', 'assignedUser:id,name,email'])->latest()->get()->map(fn (Asset $a) => [
            $a->asset_tag, $a->inventoryItem?->name, $a->inventoryItem?->warehouse?->name, $a->serial_number,
            self::CONDITIONS[$a->condition] ?? $a->condition, self::ASSET_STATUS[$a->status] ?? $a->status,
            $a->assignedUser?->email, $a->location, $a->notes,
        ])->all();

        return $this->download(self::ASSET_COLS, $rows, 'assets', 'الأصول');
    }

    public function assetsTemplate()
    {
        return $this->download(self::ASSET_COLS, [['', 'لابتوب', 'اسم المخزن', '', 'جديد', 'نشط', '', '', '']], 'assets-template', 'الأصول');
    }

    /** المطابقة بكود الأصل ثم الرقم التسلسلي. اسم الصنف لا يميّز أصلاً بعينه (عدة أصول لنفس الصنف). */
    public function assetsImport(Request $request, AssetController $assets)
    {
        return $this->import($request, self::ASSET_COLS, self::ASSET_COLS, function (array $d) use ($request, $assets) {
            $user = $request->user();
            $item = Arr::pull($d, 'item');
            $warehouseName = Arr::pull($d, 'warehouse');
            if (isset($d['condition'])) {
                $d['condition'] = $this->key(self::CONDITIONS, $d['condition']);
            }
            if (isset($d['status'])) {
                $d['status'] = $this->key(self::ASSET_STATUS, $d['status']);
            }
            if (isset($d['assigned_to'])) {
                $holders = User::query()->where('tenant_id', $user->tenant_id)->where('status', 'active')
                    ->where(fn ($q) => $q->where('email', $d['assigned_to'])->orWhere('name', $d['assigned_to']))->get(['id']);
                $this->mustBeOne($holders, 'المستلم غير موجود', 'أكثر من موظف بنفس الاسم، استخدم البريد');
                $d['assigned_to'] = $holders->first()->id;
            }

            $matches = isset($d['asset_tag']) ? $this->assets($user)->where('asset_tag', $d['asset_tag'])->get() : collect();
            if ($matches->isEmpty() && isset($d['serial_number'])) {
                $matches = $this->assets($user)->where('serial_number', $d['serial_number'])->get();
            }

            if ($matches->isNotEmpty()) {
                $this->mustBeUnique($matches, 'أكثر من أصل بنفس الرقم التسلسلي، حدد كود الأصل');
                $this->mustEdit($request, 'assets.main.edit');
                $asset = $matches->first();
                $rules = AssetController::updateRules();
                $filled = Arr::only($d, array_keys($rules));
                // applyUpdate يقرأ assigned_to دائماً: الخانة الفارغة تُبقي المستلم الحالي
                $assets->applyUpdate($asset, $this->check($filled, Arr::only($rules, array_keys($filled))) + ['assigned_to' => $asset->assigned_to]);

                return;
            }

            $warehouseId = $warehouseName === null ? null : $this->warehouse($warehouseName)->id;
            $items = $this->findItems($item, $item, $warehouseId);
            $this->mustBeOne($items, 'الصنف غير موجود', 'الصنف موجود في أكثر من مخزن، حدد المخزن');
            $assets->register($this->check(['inventory_item_id' => $items->first()->id] + $d, AssetController::storeRules()));
        });
    }

    // ───── حركة المخزون ─────

    public function movementsExport(Request $request)
    {
        $query = StockMovement::query()->with(['item' => fn ($q) => $q->withTrashed(), 'warehouse:id,name', 'client:id,name', 'user:id,name', 'project:id,name', 'costCenter:id,name'])
            ->orderByDesc('movement_date')->orderByDesc('id');
        StockMovementController::applyFilters($query, $request);
        $query->when($request->filled('ids'), fn ($q) => $q->whereKey(array_map('intval', explode(',', (string) $request->query('ids')))));
        $labels = StockMovement::typeLabels();
        $rows = $query->get()->map(fn (StockMovement $m) => [
            $m->number, $m->movement_date?->format('Y-m-d H:i'), $m->item?->name, $m->warehouse?->name, $labels[$m->type] ?? $m->type,
            (int) $m->quantity, $m->client?->name, $m->user?->name, $m->notes, $m->costCenter?->name ?? $m->cost_center, $m->project?->name,
        ])->all();

        return $this->download(['الرقم', 'التاريخ', 'الصنف', 'المخزن', 'النوع', 'الكمية', 'العميل', 'المستخدم', 'ملاحظات', 'مركز التكلفة', 'المشروع'], $rows, 'stock-movements', 'حركة المخزون');
    }

    public function movementsTemplate()
    {
        return $this->download(self::MOVEMENT_COLS, [['اسم الصنف أو كوده', 'اسم المخزن', 'إدخال', 5, '', '', '']], 'stock-movements-template', 'حركة المخزون');
    }

    public function movementsImport(Request $request, StockMovementController $movements)
    {
        return $this->import($request, self::MOVEMENT_COLS, self::MOVEMENT_COLS, function (array $d) use ($movements) {
            $key = Arr::pull($d, 'item');
            $warehouseName = Arr::pull($d, 'warehouse');
            $warehouseId = $warehouseName === null ? null : $this->activeOnly($this->warehouse($warehouseName))->id;
            if (isset($d['type'])) {
                $d['type'] = $this->key(StockMovement::typeLabels(), $d['type']);
            }
            if (($client = Arr::pull($d, 'client')) !== null) {
                $d['client_id'] = $this->clientId($client);
            }

            // صف الصنف في المخزن المطلوب، وإلا فأي صف لنفس المنتج: record ينقل الحركة لمخزنها كالإدخال اليدوي
            $items = $key === null ? collect() : $this->findItems($key, $key);
            $here = $items->where('warehouse_id', $warehouseId);
            $items = $here->isNotEmpty() ? $here : $items->unique(fn ($i) => $i->name.'|'.$i->category.'|'.$i->unit);
            $this->mustBeOne($items, 'العنصر غير موجود', 'أكثر من صنف بهذا الاسم، استخدم الكود أو حدد المخزن');

            $movements->record($this->check(
                StockMovementController::withWarehouseClient(['item_id' => $items->first()->id, 'warehouse_id' => $warehouseId] + $d),
                StockMovementController::rules(), StockMovementController::MESSAGES,
            ));
        });
    }

    // ───── المرتجع ─────

    public function returnsExport()
    {
        // نفس حد ونطاق الصفحة
        $rows = ClientMaterialReturn::query()->with(['client:id,name', 'warehouse:id,name', 'user:id,name'])->latest('id')->limit(500)->get()
            ->map(fn (ClientMaterialReturn $r) => [
                $r->created_at?->format('Y-m-d'), $r->client?->name, $r->name, $r->unit, ClientMaterialReturn::TYPES[$r->type] ?? $r->type,
                (int) $r->quantity, $r->warehouse?->name, $r->user?->name, $r->note,
            ])->all();

        return $this->download(['التاريخ', 'العميل', 'الخامة', 'الوحدة', 'النوع', 'الكمية', 'المخزن', 'المستخدم', 'ملاحظة'], $rows, 'material-returns', 'المرتجع');
    }

    public function returnsTemplate()
    {
        return $this->download(self::RETURN_COLS, [['اسم العميل أو رقمه', 'جبس', 'م2', 'رجعت للمخزن', 5, 'اسم المخزن', '']], 'material-returns-template', 'المرتجع');
    }

    public function returnsImport(Request $request, MaterialReturnService $service)
    {
        $tenantId = (int) $request->user()->tenant_id;

        return $this->import($request, self::RETURN_COLS, self::RETURN_COLS, function (array $d) use ($tenantId, $service) {
            if (($client = Arr::pull($d, 'client')) !== null) {
                $d['client_id'] = $this->clientId($client);
            }
            if (isset($d['type'])) {
                $d['type'] = $this->key(ClientMaterialReturn::TYPES, $d['type']);
            }
            if (($warehouse = Arr::pull($d, 'warehouse')) !== null) {
                $d['warehouse_id'] = $this->warehouse($warehouse)->id;
            }
            $data = $this->check($d, MaterialReturnController::storeRules($tenantId));
            $service->record((int) $data['client_id'], $data['name'], (string) ($data['unit'] ?? ''), $data['type'], (int) $data['quantity'], $data['warehouse_id'] ?? null, $data['note'] ?? null);
        });
    }

    // ───── مشترك ─────

    private function download(array $headings, array $rows, string $file, string $title)
    {
        $headings = array_values($headings);
        $rows = array_map(fn ($r) => $this->safeExportRow(array_slice($r, 0, count($headings))), $rows);

        return Excel::download(new SimpleTableExport($headings, $rows, $title), "{$file}.xlsx");
    }

    /** $cols كل أعمدة القراءة، و$required العناوين التي يجب أن يبدأ بها الملف. */
    private function import(Request $request, array $cols, array $required, callable $row)
    {
        $keys = array_keys($cols);

        return $this->importSheet($request, count($keys), fn ($lines, &$errors) => $this->eachRow($lines, $errors, function ($r) use ($keys, $row) {
            $data = [];
            foreach ($keys as $i => $key) {
                if ($r[$i] !== null) {
                    // تُزال علامة ' التي أضافها التصدير لمنع تنفيذ الصيغ
                    $data[$key] = preg_replace('/^\'(?=\s*[=+\-@])/u', '', (string) $r[$i]);
                }
            }
            $row($data);
        }), array_values($required));
    }

    private function check(array $data, array $rules, array $messages = []): array
    {
        return Validator::make($data, $rules, array_merge(validation_short_messages(), $messages), validation_attribute_labels())->validate();
    }

    private function itemCols(Request $request): array
    {
        return $request->user()->isMoneyBlind() ? Arr::except(self::ITEM_COLS, 'purchase_price') : self::ITEM_COLS;
    }

    /** أصناف المستأجر الحالي: عبر مخزنه (النموذج بلا نطاق مستأجر)، والأصناف بلا مخزن تبقى عامة. */
    private function items(): Builder
    {
        return InventoryItem::query()->where(fn ($q) => $q->whereNull('warehouse_id')->orWhereHas('warehouse'));
    }

    /** نفس تقييد صفحة الأصول، ومعه نطاق أصناف المستأجر. */
    private function assets(User $user): Builder
    {
        return Asset::query()->whereIn('inventory_item_id', $this->items()->withTrashed()->select('id'))
            ->when($user->shouldLimitAssetsToAssignedOnly(), fn ($q) => $q->where('assigned_to', $user->id));
    }

    /** بالكود (أو IT-00000 المعروض لصنف بلا كود)، وإلا بالاسم داخل المخزن إن حُدد. */
    private function findItems(?string $code, ?string $name, ?int $warehouseId = null): Collection
    {
        if ($code !== null) {
            $found = $this->items()->where('asset_tag', $code)->get();
            if ($found->isEmpty() && preg_match('/^IT-(\d+)$/i', $code, $m)) {
                $found = $this->items()->whereKey((int) $m[1])->get();
            }
            if ($found->isNotEmpty()) {
                return $found->toBase();
            }
        }

        return $name === null ? collect() : $this->items()->where('name', $name)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))->orderBy('id')->get()->toBase();
    }

    private function warehouse(string $key): Warehouse
    {
        $found = Warehouse::query()->where('code', $key)->get();
        if ($found->isEmpty()) {
            $found = Warehouse::query()->where('name', $key)->get();
        }
        $this->mustBeOne($found, 'المخزن غير موجود', 'أكثر من مخزن بنفس الاسم، استخدم الكود');

        return $found->first();
    }

    private function activeOnly(Warehouse $warehouse): Warehouse
    {
        if (! $warehouse->is_active) {
            $this->fail('المخزن غير نشط');
        }

        return $warehouse;
    }

    private function clientId(string $key): int
    {
        $found = Client::query()->where('name', $key)->get(['id']);
        if ($found->isEmpty() && ctype_digit($key)) {
            $found = Client::query()->whereKey((int) $key)->get(['id']);
        }
        $this->mustBeOne($found, 'العميل/المشروع غير موجود', 'اسم العميل مكرر، استخدم رقم العميل');

        return $found->first()->id;
    }

    /** يقبل المفتاح أو تسميته العربية؛ غير ذلك يُترك كما هو لترفضه قواعد التحقق. */
    private function key(array $labels, string $value): string
    {
        $key = array_search($value, $labels, true);

        return $key === false ? $value : (string) $key;
    }

    private function mustEdit(Request $request, string $permission): void
    {
        if (! $request->user()->can($permission)) {
            $this->fail('الصف يحدّث سجلاً موجوداً ولا تملك صلاحية التعديل');
        }
    }

    private function mustBeUnique(Collection $matches, string $message): void
    {
        if ($matches->count() > 1) {
            $this->fail($message);
        }
    }

    private function mustBeOne(Collection $matches, string $missing, string $many): void
    {
        if ($matches->isEmpty()) {
            $this->fail($missing);
        }
        $this->mustBeUnique($matches, $many);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
