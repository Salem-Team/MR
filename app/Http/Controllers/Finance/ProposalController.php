<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Client;
use App\Models\Finance\Proposal;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ProposalController extends Controller
{
    use AuthorizesCrud;

    /**
     * @return array{0:string,1:string}
     */
    private function safeSort(Request $request): array
    {
        $allowed = [
            'id' => 'id',
            'proposal_number' => 'proposal_number',
            'client_name' => 'client_name',
            'status' => 'status',
            'proposal_date' => 'proposal_date',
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
        $this->authorize('finance.proposals.view');
        [$sortField, $sortDirection] = $this->safeSort($request);
        $query = Proposal::query()
            ->orderBy($sortField, $sortDirection)->orderByDesc('id');

        $query->search($request->search);
        $query->ofStatus($request->status);
        $query->forClient($request->client_id);

        $proposals = $query->paginate($this->perPage($request, 15))->withQueryString();

        $stats = [
            'total' => Proposal::count(),
            'draft' => Proposal::where('status', 'draft')->count(),
            'sent' => Proposal::where('status', 'sent')->count(),
            'accepted' => Proposal::where('status', 'accepted')->count(),
            'rejected' => Proposal::where('status', 'rejected')->count(),
        ];

        $clients = Client::forFinanceContext()->select('id', 'name', 'email', 'sort_order')->registryOrdered()->get();

        $can = $this->crudCan($request, [
            'create' => 'finance.proposals.create',
            'edit' => 'finance.proposals.edit',
            'delete' => 'finance.proposals.delete',
        ]);

        return Inertia::render('Finance/Proposals/Index', [
            'proposals' => $proposals,
            'stats' => $stats,
            'clients' => $clients,
            'filters' => $request->only(['search', 'status', 'client_id', 'sort', 'direction']),
            'can' => $can,
        ]);
    }

    public function create(): InertiaResponse
    {
        $this->authorize('finance.proposals.create');
        $clients = Client::select('id', 'name', 'email', 'phone', 'address', 'sort_order')->registryOrdered()->get();

        return Inertia::render('Finance/Proposals/Create', [
            'clients' => $clients,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('finance.proposals.create');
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
            'proposal_date' => 'required|date',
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

        $proposal = Proposal::create([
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
            'proposal_date' => $validated['proposal_date'],
            'expiry_date' => $validated['expiry_date'] ?? null,
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('finance.proposals.show', $proposal)
            ->with('success', 'تم إنشاء المقترح بنجاح');
    }

    public function show(Proposal $proposal): InertiaResponse
    {
        $this->authorize('finance.proposals.view');
        $proposal->load(['client:id,name,email', 'creator:id,name']);

        $data = [
            'id' => $proposal->id,
            'proposal_number' => $proposal->proposal_number,
            'client_id' => $proposal->client_id,
            'client_name' => $proposal->client_name,
            'client_email' => $proposal->client_email,
            'client_phone' => $proposal->client_phone,
            'client_address' => $proposal->client_address,
            'items' => $proposal->items ?? [],
            'subtotal' => (float) $proposal->subtotal,
            'tax_rate' => (float) $proposal->tax_rate,
            'tax_amount' => (float) $proposal->tax_amount,
            'total' => (float) $proposal->total,
            'currency' => $proposal->currency,
            'status' => $proposal->status,
            'status_label' => $this->statusLabel($proposal->status),
            'proposal_date' => $proposal->proposal_date?->format('Y-m-d'),
            'expiry_date' => $proposal->expiry_date?->format('Y-m-d'),
            'description' => $proposal->description,
            'notes' => $proposal->notes,
            'created_at' => $proposal->created_at?->format('Y-m-d H:i'),
            'creator' => $proposal->creator ? ['name' => $proposal->creator->name] : null,
        ];

        return Inertia::render('Finance/Proposals/Show', [
            'proposal' => $data,
        ]);
    }

    public function edit(Proposal $proposal): InertiaResponse|\Illuminate\Http\RedirectResponse
    {
        $this->authorize('finance.proposals.edit');
        if (! in_array($proposal->status, ['draft', 'sent'], true)) {
            return redirect()->route('finance.proposals.show', $proposal)
                ->with('error', 'لا يمكن تعديل مقترح مقبول أو مرفوض.');
        }

        $clients = Client::select('id', 'name', 'email', 'phone', 'address', 'sort_order')->registryOrdered()->get();

        return Inertia::render('Finance/Proposals/Edit', [
            'proposal' => [
                'id' => $proposal->id,
                'proposal_number' => $proposal->proposal_number,
                'client_id' => $proposal->client_id,
                'client_name' => $proposal->client_name,
                'items' => $proposal->items ?? [],
                'tax_rate' => (float) $proposal->tax_rate,
                'currency' => $proposal->currency,
                'status' => $proposal->status,
                'proposal_date' => $proposal->proposal_date?->format('Y-m-d'),
                'expiry_date' => $proposal->expiry_date?->format('Y-m-d'),
                'description' => $proposal->description,
                'notes' => $proposal->notes,
            ],
            'clients' => $clients,
        ]);
    }

    public function update(Request $request, Proposal $proposal)
    {
        $this->authorize('finance.proposals.edit');
        if (! in_array($proposal->status, ['draft', 'sent'], true)) {
            return redirect()->route('finance.proposals.show', $proposal)
                ->with('error', 'لا يمكن تعديل مقترح مقبول أو مرفوض.');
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
            'proposal_date' => 'required|date',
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

        $proposal->update([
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
            'proposal_date' => $validated['proposal_date'],
            'expiry_date' => $validated['expiry_date'] ?? null,
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        return redirect()->route('finance.proposals.show', $proposal)
            ->with('success', 'تم تحديث المقترح بنجاح');
    }

    public function destroy(Proposal $proposal)
    {
        $this->authorize('finance.proposals.delete');
        if (! in_array($proposal->status, ['draft', 'sent'], true)) {
            return redirect()->route('finance.proposals.index')
                ->with('error', 'لا يمكن حذف مقترح مقبول أو مرفوض.');
        }

        $proposal->delete();

        return redirect()->route('finance.proposals.index')
            ->with('success', 'تم حذف المقترح بنجاح');
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'draft' => 'مسودة',
            'sent' => 'مرسلة',
            'accepted' => 'مقبولة',
            'rejected' => 'مرفوضة',
            default => $status,
        };
    }
}
