<?php

namespace App\Http\Controllers;

use App\Contracts\StockAvailability;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\ClientMaterial;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\ClientWorkflowService;
use App\Services\NotificationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** المكتب الفني: لا يعرض ولا يقبل أي أسعار أو بيانات مالية. */
class TechnicalOfficeController extends Controller
{
    /** قوائم بيضاء: أي نوع ملف/نشاط خارجها لا يصل للمكتب الفني (file_type نص حر). */
    private const FILE_TYPES = ['2d', '3d', 'site_visit', 'design', 'drawings'];

    private const ACTIVITY_ACTIONS = ['workflow_updated', 'supply_order_created', 'supply_order_received', 'supply_order_cancelled', 'client_created', 'transferred_to_sales'];

    public function index(Request $request): InertiaResponse
    {
        $user = $request->user();
        $q = trim((string) $request->query('q'));

        $requests = ClientAssignment::query()->with('client')
            ->whereNull('completed_at')->where('stage', 'materials')
            ->when(! $user->isSuperAdminOrAdmin(), fn ($b) => $b->where('user_id', $user->id))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->whereHas('client', fn ($c) => $c->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))
                ->orWhereHas('client.materials', fn ($m) => $m->where('name', 'like', "%{$q}%"))))
            ->latest('assigned_at')->limit(200)->get()
            ->filter(fn ($a) => $a->client)
            ->map(fn ($a) => [
                'id' => $a->client->id, 'name' => $a->client->name, 'phone' => $a->client->phone,
                'unit_type' => $a->client->unit_type, 'unit_area' => $a->client->unit_area,
                'assigned_at' => $a->assigned_at?->toDateString(),
                'materials_count' => $a->client->materials()->count(),
                'shortage_count' => $a->client->materials()->where('availability', '!=', 'available')->count(),
            ])->values();

        return Inertia::render('TechnicalOffice/Index', ['requests' => $requests, 'q' => $q, 'eligible' => $this->openClients($user, true)]);
    }

    /** إضافة طلب دراسة: عميل موجود فعلاً في مرحلة الخامات وبدون خامات (لا يُنشأ عميل ولا تُنقل مرحلة من هنا). */
    public function storeRequest(Request $request, StockAvailability $stock)
    {
        $client = $this->clientFromInput($request);
        if ($client->materials()->exists()) {
            throw ValidationException::withMessages(['client_id' => 'العميل لديه خامات بالفعل']);
        }
        $client->materials()->create($this->materialData($request, $stock, $client));

        return redirect("/technical-office/{$client->id}");
    }

    /** إضافة نقص: الحالة مشتقة من الكميات، وخامة بنفس الاسم والوحدة للعميل تُحدَّث بدل التكرار. */
    public function storeShortage(Request $request, StockAvailability $stock)
    {
        $client = $this->clientFromInput($request);
        $request->validate(['available_qty' => ['required', 'numeric', 'min:0', 'lt:quantity']]);
        $request->merge(['availability' => (float) $request->input('available_qty') > 0 ? 'partial' : 'unavailable']);
        $data = $this->materialData($request, $stock, $client);
        $existing = $client->materials()->where('name', $data['name'])->where('unit', $data['unit'])->first();
        if ($existing) {
            $existing->update($data + ($data['availability'] === 'available' ? ['supply_order_id' => null] : []));
        } else {
            $client->materials()->create($data);
        }

        return back();
    }

    public function show(Request $request, Client $client): InertiaResponse
    {
        $user = $request->user();
        $this->guard($client, $user);
        $blind = $user->isMoneyBlind();

        $materials = $client->materials()->orderBy('id')->get()->map(fn (ClientMaterial $m) => [
            'id' => $m->id, 'name' => $m->name, 'spec' => $m->spec, 'quantity' => (float) $m->quantity, 'unit' => $m->unit,
            'availability' => $m->availability, 'available_qty' => (float) $m->available_qty, 'missing' => max(0, $m->missingQty()),
            'supply_order_id' => $m->supply_order_id, 'note' => $m->note,
        ]);
        $orders = SupplyOrder::query()->where('client_id', $client->id)->withCount('materials')->latest('id')->get()
            ->map(fn ($o) => ['id' => $o->id, 'number' => $o->number, 'status' => $o->status, 'materials_count' => $o->materials_count, 'requested_at' => $o->requested_at?->toDateString()]);

        $docs = ClientDocument::query()->where('client_id', $client->id)->whereIn('file_type', self::FILE_TYPES)->latest('id')->get()
            ->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'file_type' => $d->file_type, 'url' => $d->download_url]);

        $activities = ClientActivity::query()->where('client_id', $client->id)
            ->whereIn('action', self::ACTIVITY_ACTIONS)
            ->when($blind, fn ($b) => $b->where('description', 'not like', '%العرض والعقد%'))
            ->latest('id')->limit(50)->get()
            ->map(fn ($a) => ['id' => $a->id, 'description' => $a->description, 'created_at' => $a->created_at?->toDateTimeString()]);

        return Inertia::render('TechnicalOffice/Review', [
            'client' => $client->only('id', 'name', 'phone', 'unit_type', 'unit_location', 'unit_finishing', 'unit_area'),
            'engineer' => ClientAssignment::query()->where('client_id', $client->id)->where('stage', 'visit')->whereNotNull('user_id')->latest('id')->first()?->user?->name,
            'visitFiles' => $docs->values(),
            'documents' => $docs,
            'activities' => $activities,
            'materials' => $materials,
            'summary' => [
                'total' => $materials->count(),
                'available' => $materials->where('availability', 'available')->count(),
                'partial' => $materials->where('availability', 'partial')->count(),
                'unavailable' => $materials->where('availability', 'unavailable')->count(),
            ],
            'supplyOrders' => $orders,
            'canComplete' => $materials->isNotEmpty() && ! $materials->contains(fn ($m) => $m['availability'] !== 'available' && ! $m['supply_order_id']),
            'stages' => $this->stages($client, $blind),
        ]);
    }

    public function storeMaterial(Request $request, Client $client, StockAvailability $stock)
    {
        $this->guard($client, $request->user());
        $client->materials()->create($this->materialData($request, $stock, $client));

        return back();
    }

    public function updateMaterial(Request $request, Client $client, ClientMaterial $material, StockAvailability $stock)
    {
        $this->guard($client, $request->user());
        abort_unless($material->client_id === $client->id, 404);
        $data = $this->materialData($request, $stock, $client);
        if ($data['availability'] === 'available') {
            $data['supply_order_id'] = null;
        }
        $material->update($data);

        return back();
    }

    public function supplyOrder(Request $request, Client $client)
    {
        $user = $request->user();
        $this->guard($client, $user);
        // اختيار اختياري (نافذة الإضافة): خامات محددة وكمية لكل منها ≤ الناقص؛ بدونه تُغطى كل الناقصة.
        $picked = $request->validate([
            'materials' => ['sometimes', 'array', 'min:1'],
            'materials.*.id' => ['required', 'integer'],
            'materials.*.qty' => ['required', 'numeric', 'gt:0'],
        ])['materials'] ?? null;

        DB::transaction(function () use ($client, $user, $picked) {
            Client::query()->withoutGlobalScopes()->whereKey($client->id)->lockForUpdate()->first();
            $short = $client->materials()->where('availability', '!=', 'available')->whereNull('supply_order_id')->get();
            if ($picked) {
                $short = $short->whereIn('id', array_column($picked, 'id'))->values();
                foreach ($picked as $p) {
                    $m = $short->firstWhere('id', (int) $p['id']);
                    if (! $m || (float) $p['qty'] > $m->missingQty()) {
                        throw ValidationException::withMessages(['materials' => 'خامة غير صالحة أو كمية أكبر من الناقص']);
                    }
                }
            }
            if ($short->isEmpty()) {
                throw ValidationException::withMessages(['materials' => 'لا توجد خامات ناقصة بدون أمر توريد']);
            }
            $order = $this->createOrder($client, $user);
            ClientMaterial::query()->whereKey($short->modelKeys())->update(['supply_order_id' => $order->id]);
            ClientActivity::log($client->id, $user->id, 'supply_order_created', "طلب أمر توريد {$order->number} لعدد {$short->count()} خامة");

            $finance = User::query()->withoutGlobalScope('tenant')->where('tenant_id', $client->tenant_id)->where('status', 'active');
            $staff = (clone $finance)->where('role', 'accountant')->get();
            foreach ($staff->isEmpty() ? $finance->where('role', 'admin')->get() : $staff as $u) {
                NotificationService::activity($u, 'أمر توريد جديد', "أمر التوريد {$order->number} للعميل {$client->name}", '/technical-office/shortages?tab=orders');
            }
        });

        return back();
    }

    public function updateSupplyOrder(Request $request, SupplyOrder $order)
    {
        $this->guard($order->client, $request->user());
        $status = $request->validate(['status' => ['required', 'in:cancelled,received']])['status'];
        $allowed = $status === 'cancelled' ? ['requested'] : ['requested', 'ordered'];
        if (! in_array($order->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'لا يمكن تغيير حالة الأمر']);
        }
        DB::transaction(function () use ($order, $status, $request) {
            $order->update(['status' => $status, 'received_at' => $status === 'received' ? now() : null]);
            if ($status === 'cancelled') {
                $order->materials()->update(['supply_order_id' => null]);
            }
            ClientActivity::log($order->client_id, $request->user()->id, 'supply_order_'.$status, ($status === 'received' ? 'استلام' : 'إلغاء')." أمر التوريد {$order->number}");
        });

        return back();
    }

    public function complete(Request $request, Client $client, ClientWorkflowService $workflow)
    {
        $this->guard($client, $request->user());
        $workflow->complete($client, $request->user(), 'materials');

        return redirect('/technical-office');
    }

    public function shortages(Request $request): InertiaResponse
    {
        $shortages = ClientMaterial::query()->with(['client:id,name', 'supplyOrder:id,number,status'])
            ->where('availability', '!=', 'available')->latest('id')->limit(500)->get()
            ->map(fn (ClientMaterial $m) => [
                'id' => $m->id, 'client_id' => $m->client_id, 'client' => $m->client?->name, 'name' => $m->name, 'unit' => $m->unit,
                'quantity' => (float) $m->quantity, 'missing' => $m->missingQty(),
                'order_number' => $m->supplyOrder?->number, 'order_status' => $m->supplyOrder?->status,
            ]);
        $orders = SupplyOrder::query()->with('client:id,name')->withCount('materials')->latest('id')->limit(200)->get()
            ->map(fn ($o) => ['id' => $o->id, 'number' => $o->number, 'client' => $o->client?->name, 'status' => $o->status, 'materials_count' => $o->materials_count, 'requested_at' => $o->requested_at?->toDateString()]);

        return Inertia::render('TechnicalOffice/Shortages', ['shortages' => $shortages, 'orders' => $orders, 'clients' => $this->openClients($request->user()), 'tab' => $request->query('tab') === 'orders' ? 'orders' : 'shortages']);
    }

    /** رقم SO-{سنة}-{تسلسل} من أكبر تسلسل موجود؛ يعيد المحاولة عند تعارض unique(tenant_id, number). */
    private function createOrder(Client $client, User $user): SupplyOrder
    {
        for ($i = 1; ; $i++) {
            $prefix = 'SO-'.now()->year.'-';
            $max = SupplyOrder::query()->where('tenant_id', $client->tenant_id)->where('number', 'like', $prefix.'%')->pluck('number')
                ->map(fn ($n) => (int) substr($n, strlen($prefix)))->max() ?? 0;
            try {
                return DB::transaction(fn () => SupplyOrder::create([
                    'tenant_id' => $client->tenant_id, 'client_id' => $client->id, 'status' => 'requested',
                    'number' => sprintf('%s%03d', $prefix, $max + $i), 'requested_by' => $user->id, 'requested_at' => now(),
                ]));
            } catch (UniqueConstraintViolationException $e) {
                if ($i >= 5) {
                    throw $e;
                }
            }
        }
    }

    /** عملاء مرحلة الخامات المفتوحة المرئيون للمستخدم (id واسم فقط). */
    private function openClients(User $user, bool $withoutMaterials = false)
    {
        return ClientAssignment::query()->with('client:id,name')->whereNull('completed_at')->where('stage', 'materials')
            ->when(! $user->isSuperAdminOrAdmin(), fn ($b) => $b->where('user_id', $user->id))
            ->when($withoutMaterials, fn ($b) => $b->whereDoesntHave('client.materials'))
            ->latest('assigned_at')->limit(200)->get()->filter(fn ($a) => $a->client)
            ->map(fn ($a) => ['id' => $a->client->id, 'name' => $a->client->name])->unique('id')->values();
    }

    private function clientFromInput(Request $request): Client
    {
        $client = Client::findOrFail($request->validate(['client_id' => ['required', 'integer']])['client_id']);
        $this->guard($client, $request->user());

        return $client;
    }

    /** الأدمن أو مسؤول مرحلة الخامات المفتوحة للعميل فقط. */
    private function guard(Client $client, User $user): void
    {
        $open = ClientAssignment::query()->where('client_id', $client->id)->whereNull('completed_at')->where('stage', 'materials')->first();
        abort_unless($open && ($user->isSuperAdminOrAdmin() || (int) $open->user_id === (int) $user->id), 403);
    }

    private function materialData(Request $request, StockAvailability $stock, Client $client): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'spec' => ['nullable', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit' => ['required', 'string', 'max:50'],
            'availability' => ['required', 'in:available,partial,unavailable'],
            'available_qty' => [Rule::requiredIf($request->input('availability') === 'partial'), 'nullable', 'numeric', ...($request->input('availability') === 'partial' ? ['gt:0', 'lt:quantity'] : [])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        // المخزون لو مربوط يحدد الكمية المتاحة والحالة، وإلا تُدخل يدوياً.
        $qty = $stock->availableQty($data['name'], $data['unit'], (int) $client->tenant_id);
        if ($qty !== null) {
            $data['available_qty'] = min($qty, (float) $data['quantity']);
            $data['availability'] = $data['available_qty'] <= 0 ? 'unavailable' : ($data['available_qty'] >= $data['quantity'] ? 'available' : 'partial');
        }

        $data['available_qty'] = match ($data['availability']) {
            'available' => $data['quantity'],
            'unavailable' => 0,
            default => $data['available_qty'],
        };

        return $data;
    }

    /** 3 مراحل لغير المالية/الأدمن؛ الخامسة والرابعة تُحسبان من الصفوف الموجودة. */
    private function stages(Client $client, bool $blind): array
    {
        $rows = ClientAssignment::query()->where('client_id', $client->id)->get();
        $status = fn (string $s) => $rows->contains(fn ($r) => $r->stage === $s && ! $r->completed_at) ? 'current'
            : ($rows->contains(fn ($r) => $r->stage === $s && $r->completed_at) ? 'done' : 'upcoming');

        $stages = [
            ['key' => 'data', 'label' => 'بيانات العميل', 'status' => $status('data')],
            ['key' => 'visit', 'label' => 'المعاينة', 'status' => $status('visit')],
            ['key' => 'materials', 'label' => 'الدراسة الفنية', 'status' => $status('materials')],
        ];
        if (! $blind) {
            $offer = $status('offer');
            $stages[] = ['key' => 'offer', 'label' => 'العرض المالي', 'status' => $offer];
            $stages[] = ['key' => 'contract', 'label' => 'العقد والتنفيذ', 'status' => $offer === 'done' ? 'current' : 'upcoming'];
        }

        return $stages;
    }
}
