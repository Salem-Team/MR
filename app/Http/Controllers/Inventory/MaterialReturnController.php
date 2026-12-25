<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientMaterial;
use App\Models\ClientMaterialReturn;
use App\Models\Warehouse;
use App\Services\Inventory\MaterialReturnService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class MaterialReturnController extends Controller
{
    public function index(Request $request, MaterialReturnService $service)
    {
        $returns = ClientMaterialReturn::query()->with(['client:id,name', 'warehouse:id,name', 'user:id,name'])->latest('id')->limit(500)->get()
            ->map(fn (ClientMaterialReturn $r) => [
                'id' => $r->id, 'date' => $r->created_at?->format('Y-m-d'), 'client' => $r->client?->name,
                'key' => $service::key($r->client_id, $r->name, $r->unit), 'client_id' => $r->client_id,
                'name' => $r->name, 'unit' => $r->unit, 'type' => $r->type, 'quantity' => $r->quantity, 'request_qty' => $r->request_qty,
                'warehouse_id' => $r->warehouse_id, 'warehouse' => $r->warehouse?->name, 'user' => $r->user?->name, 'note' => $r->note, 'project_id' => $r->project_id,
            ]);

        // خيارات الإضافة: كل صنف خرج للعميل من المخزن + خامات طلبه
        $products = [];
        $blank = ['dispensed' => 0, 'requested' => 0, 'delivered_qty' => 0, 'warehouse_id' => null];
        foreach (ClientMaterial::query()->orderByDesc('delivered_qty')->orderByDesc('id')->get() as $m) {
            $products[$service::key($m->client_id, $m->name, $m->unit)] ??= [
                'client_id' => $m->client_id, 'name' => $m->name, 'unit' => (string) $m->unit, 'requested' => (float) $m->quantity,
                'delivered_qty' => (int) $m->delivered_qty, 'warehouse_id' => $m->warehouse_id,
            ] + $blank;
        }
        foreach ($service->dispensed() as $key => $row) {
            $products[$key] ??= ['client_id' => $row['client_id'], 'name' => $row['name'], 'unit' => $row['unit']] + $blank;
            $products[$key]['dispensed'] = max(0, $row['qty']);
        }
        $clients = Client::query()->whereKey(array_column($products, 'client_id'))->pluck('name', 'id');
        $products = collect($products)->map(fn ($p, $key) => $p + ['key' => $key, 'client' => $clients[$p['client_id']] ?? null])->values();

        $warehouses = Warehouse::withoutGlobalScope('tenant')->where('tenant_id', $request->user()->tenant_id)->where('is_active', true)->orderBy('id')->get(['id', 'name']);

        $projects = StockMovementController::accessibleProjects($request->user())->orderBy('name')->get(['id', 'name', 'client_id']);

        return Inertia::render('Inventory/Returns', compact('returns', 'products', 'warehouses', 'projects'));
    }

    public function store(Request $request, MaterialReturnService $service)
    {
        $data = $request->validate(self::storeRules($request->user()->tenant_id));
        $service->record((int) $data['client_id'], $data['name'], (string) ($data['unit'] ?? ''), $data['type'], (int) $data['quantity'], $data['warehouse_id'] ?? null, $data['note'] ?? null, self::projectFor($request, (int) $data['client_id'], $data['project_id'] ?? null));

        return back();
    }

    public function update(Request $request, ClientMaterialReturn $materialReturn, MaterialReturnService $service)
    {
        abort_unless((int) $materialReturn->tenant_id === (int) $request->user()->tenant_id, 404);
        $data = $request->validate(self::rules($request->user()->tenant_id));
        $service->update($materialReturn, $data['type'], (int) $data['quantity'], $data['warehouse_id'] ?? null, $data['note'] ?? null,
            array_key_exists('project_id', $data) ? self::projectFor($request, (int) $materialReturn->client_id, $data['project_id']) : $materialReturn->project_id);

        return back();
    }

    /** المشروع اختياري، لكن إن حُدد يكون للعميل نفسه ومتاحاً للمستخدم. */
    public static function projectFor(Request $request, int $clientId, mixed $projectId): ?int
    {
        if (! $projectId) {
            return null;
        }
        if (! StockMovementController::accessibleProjects($request->user())->where('client_id', $clientId)->whereKey($projectId)->exists()) {
            throw ValidationException::withMessages(['project_id' => 'المشروع لا يخص هذا العميل']);
        }

        return (int) $projectId;
    }

    public static function storeRules(int $tenantId): array
    {
        return [
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')->where('tenant_id', $tenantId)],
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:50'],
        ] + self::rules($tenantId);
    }

    private static function rules(int $tenantId): array
    {
        return [
            'type' => ['required', 'in:returned,external'],
            'quantity' => ['required', 'integer', 'min:1'],
            'warehouse_id' => ['nullable', 'required_if:type,returned', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId)->where('is_active', true)->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:1000'],
            'project_id' => ['nullable', 'integer'],
        ];
    }
}
