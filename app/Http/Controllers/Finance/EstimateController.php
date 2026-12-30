<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Client;
use App\Models\Finance\Estimate;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class EstimateController extends Controller
{
    use AuthorizesCrud;

    /**
     * @return array{0:string,1:string}
     */
    private function safeSort(Request $request): array
    {
        $allowed = [
            'id' => 'id',
            'estimate_number' => 'estimate_number',
            'client_name' => 'client_name',
            'status' => 'status',
            'estimate_date' => 'estimate_date',
            'expiry_date' => 'expiry_date',
            'total' => 'total',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ];
        $requestedSort = (string) $request->get('sort', 'created_at');
        $requestedDirection = strtolower((string) $request->get('direction', 'desc'));
        $sortField = $allowed[$requestedSort] ?? 'created_at';
        $sortDirection = in_array($requestedDirection, ['asc', 'desc'], true) ? $requestedDirection : 'desc';

        return [$sortField, $sortDirection];
    }

    public function index(Request $request): InertiaResponse
    {
        $this->authorize('finance.estimates.view');
        [$sortField, $sortDirection] = $this->safeSort($request);
        $query = Estimate::query()
            ->orderBy($sortField, $sortDirection)->orderByDesc('id');

        $query->search($request->search);
        $query->ofStatus($request->status);
        $query->forClient($request->client_id);

        $estimates = $query->paginate($this->perPage($request, 15))->withQueryString();

        $stats = [
            'total' => Estimate::count(),
            'draft' => Estimate::where('status', 'draft')->count(),
            'sent' => Estimate::where('status', 'sent')->count(),
            'accepted' => Estimate::where('status', 'accepted')->count(),
            'rejected' => Estimate::where('status', 'rejected')->count(),
            'expired' => Estimate::where('status', 'expired')->count(),
        ];

        $clients = Client::forFinanceContext()->select('id', 'name', 'email', 'sort_order')->registryOrdered()->get();

        $can = $this->crudCan($request, [
            'create' => 'finance.estimates.create',
            'edit' => 'finance.estimates.edit',
            'delete' => 'finance.estimates.delete',
        ]);

        return Inertia::render('Finance/Estimates/Index', [
            'estimates' => $estimates,
            'stats' => $stats,
            'clients' => $clients,
            'filters' => $request->only(['search', 'status', 'client_id', 'sort', 'direction']),
            'can' => $can,
        ]);
    }

    public function create(): InertiaResponse
    {
        $this->authorize('finance.estimates.create');
        $clients = Client::forFinanceContext()->select('id', 'name', 'email', 'phone', 'address', 'sort_order')->registryOrdered()->get();

        return Inertia::render('Finance/Estimates/Create', [
            'clients' => $clients,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('finance.estimates.create');
        $validated = $request->validateForm([
            'client_id' => ['required', Client::existsInFinanceContextRule()],
            'currency' => 'required|string|max:10',
            'items' => 'required|array|min:1',
            'items.*.description' => 'nullable|string|max:500',
            'items.*.quantity' => 'required|numeric|min:0',
            'items.*.rate' => 'required|numeric|min:0',
            'items.*.amount' => 'nullable|numeric|min:0',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'status' => 'nullable|in:draft,sent',
            'estimate_date' => 'required|date',
            'expiry_date' => 'nullable|date',
            'description' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:2000',
        ]);

        $client = Client::forFinanceContext()->findOrFail($validated['client_id']);
        $items = $validated['items'];
        foreach ($items as &$item) {
            $item['amount'] = ($item['quantity'] ?? 0) * ($item['rate'] ?? 0);
        }
        unset($item);

        $subtotal = array_sum(array_column($items, 'amount'));
        $taxRate = (float) ($validated['tax_rate'] ?? \App\Models\ModuleSetting::get('estimation.default_tax_rate', 0));
        $validityDays = \App\Models\ModuleSetting::get('estimation.estimate_validity_days');
        $taxAmount = round($subtotal * ($taxRate / 100), 2);
        $total = $subtotal + $taxAmount;

        $estimate = Estimate::create([
            'client_id' => $validated['client_id'],
            'client_name' => $client->name,
            'client_email' => $client->email,
            'client_phone' => $client->phone,
            'client_address' => $client->address,
            'items' => $items,
            'subtotal' => $subtotal,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'total' => $total,
            'currency' => $validated['currency'],
            'status' => $validated['status'] ?? 'draft',
            'estimate_date' => $validated['estimate_date'],
            'expiry_date' => $validated['expiry_date'] ?? ($validityDays ? now()->addDays((int) $validityDays)->toDateString() : null),
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('finance.estimates.show', $estimate)
            ->with('success', 'تم إنشاء التقدير بنجاح');
    }

    public function show(Estimate $estimate): InertiaResponse
    {
        $this->authorize('finance.estimates.view');
        $estimate->load(['client:id,name,email', 'creator:id,name']);

        $estimateData = [
            'id' => $estimate->id,
            'estimate_number' => $estimate->estimate_number,
            'client_id' => $estimate->client_id,
            'client_name' => $estimate->client_name,
            'client_email' => $estimate->client_email,
            'client_phone' => $estimate->client_phone,
            'client_address' => $estimate->client_address,
            'items' => $estimate->items ?? [],
            'subtotal' => (float) $estimate->subtotal,
            'tax_rate' => (float) $estimate->tax_rate,
            'tax_amount' => (float) $estimate->tax_amount,
            'total' => (float) $estimate->total,
            'currency' => $estimate->currency,
            'status' => $estimate->status,
            'status_label' => $this->statusLabel($estimate->status),
            'estimate_date' => $estimate->estimate_date?->format('Y-m-d'),
            'expiry_date' => $estimate->expiry_date?->format('Y-m-d'),
            'description' => $estimate->description,
            'notes' => $estimate->notes,
            'created_at' => $estimate->created_at?->format('Y-m-d H:i'),
            'creator' => $estimate->creator ? ['name' => $estimate->creator->name] : null,
        ];

        return Inertia::render('Finance/Estimates/Show', [
            'estimate' => $estimateData,
        ]);
    }

    public function edit(Estimate $estimate): InertiaResponse|\Illuminate\Http\RedirectResponse
    {
        $this->authorize('finance.estimates.edit');
        if (! in_array($estimate->status, ['draft', 'sent'], true)) {
            return redirect()->route('finance.estimates.show', $estimate)
                ->with('error', 'لا يمكن تعديل تقدير مقبول أو مرفوض أو منتهٍ.');
        }

        $estimate->load(['client:id,name,email,phone,address']);

        $clients = Client::forFinanceContext()->select('id', 'name', 'email', 'phone', 'address', 'sort_order')->registryOrdered()->get();

        return Inertia::render('Finance/Estimates/Edit', [
            'estimate' => [
                'id' => $estimate->id,
                'estimate_number' => $estimate->estimate_number,
                'client_id' => $estimate->client_id,
                'client_name' => $estimate->client_name,
                'client_email' => $estimate->client_email,
                'client_phone' => $estimate->client_phone,
                'client_address' => $estimate->client_address,
                'items' => $estimate->items ?? [],
                'subtotal' => (float) $estimate->subtotal,
                'tax_rate' => (float) $estimate->tax_rate,
                'tax_amount' => (float) $estimate->tax_amount,
                'total' => (float) $estimate->total,
                'currency' => $estimate->currency,
                'status' => $estimate->status,
                'estimate_date' => $estimate->estimate_date?->format('Y-m-d'),
                'expiry_date' => $estimate->expiry_date?->format('Y-m-d'),
                'description' => $estimate->description,
                'notes' => $estimate->notes,
            ],
            'clients' => $clients,
        ]);
    }

    public function update(Request $request, Estimate $estimate)
    {
        $this->authorize('finance.estimates.edit');
        if (! in_array($estimate->status, ['draft', 'sent'], true)) {
            return redirect()->route('finance.estimates.show', $estimate)
                ->with('error', 'لا يمكن تعديل تقدير مقبول أو مرفوض أو منتهٍ.');
        }

        $validated = $request->validateForm([
            'client_id' => ['required', Client::existsInFinanceContextRule()],
            'currency' => 'required|string|max:10',
            'items' => 'required|array|min:1',
            'items.*.description' => 'nullable|string|max:500',
            'items.*.quantity' => 'required|numeric|min:0',
            'items.*.rate' => 'required|numeric|min:0',
            'items.*.amount' => 'nullable|numeric|min:0',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'status' => 'nullable|in:draft,sent',
            'estimate_date' => 'required|date',
            'expiry_date' => 'nullable|date',
            'description' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:2000',
        ]);

        $client = Client::forFinanceContext()->findOrFail($validated['client_id']);
        $items = $validated['items'];
        foreach ($items as &$item) {
            $item['amount'] = ($item['quantity'] ?? 0) * ($item['rate'] ?? 0);
        }
        unset($item);

        $subtotal = array_sum(array_column($items, 'amount'));
        $taxRate = (float) ($validated['tax_rate'] ?? 0);
        $taxAmount = round($subtotal * ($taxRate / 100), 2);
        $total = $subtotal + $taxAmount;

        $estimate->update([
            'client_id' => $validated['client_id'],
            'client_name' => $client->name,
            'client_email' => $client->email,
            'client_phone' => $client->phone,
            'client_address' => $client->address,
            'items' => $items,
            'subtotal' => $subtotal,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'total' => $total,
            'currency' => $validated['currency'],
            'status' => $validated['status'] ?? 'draft',
            'estimate_date' => $validated['estimate_date'],
            'expiry_date' => $validated['expiry_date'] ?? null,
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        return redirect()->route('finance.estimates.show', $estimate)
            ->with('success', 'تم تحديث التقدير بنجاح');
    }

    public function destroy(Estimate $estimate)
    {
        $this->authorize('finance.estimates.delete');
        if (! in_array($estimate->status, ['draft', 'sent'], true)) {
            return redirect()->route('finance.estimates.index')
                ->with('error', 'لا يمكن حذف تقدير مقبول أو مرفوض أو منتهٍ.');
        }

        $estimate->delete();

        return redirect()->route('finance.estimates.index')
            ->with('success', 'تم حذف التقدير بنجاح');
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'draft' => 'مسودة',
            'sent' => 'مرسلة',
            'accepted' => 'مقبولة',
            'rejected' => 'مرفوضة',
            'expired' => 'منتهية',
            default => $status,
        };
    }
}
