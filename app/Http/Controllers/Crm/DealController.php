<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Deal;
use App\Models\Finance\PriceQuote;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DealController extends Controller
{
    use AuthorizesCrud;

    public function index(Request $request): InertiaResponse
    {
        $this->authorize('crm.deals.view');

        $sort = $request->get('sort');
        $sort = in_array($sort, ['created_at', 'title', 'value', 'stage', 'expected_close_date'], true) ? $sort : 'created_at';

        $query = Deal::query()
            ->with(['client:id,name,company', 'owner:id,name'])
            ->orderByDesc($sort);

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$search}%"));
            });
        }

        $query->ofStage($request->get('stage'));
        $query->forOwner($request->integer('owner_id') ?: null);
        $query->forClient($request->integer('client_id') ?: null);

        $deals = $query->paginate($this->perPage($request, 15))->withQueryString();

        $can = $this->crudCan($request, [
            'create' => 'crm.deals.create',
            'edit' => 'crm.deals.edit',
            'delete' => 'crm.deals.delete',
        ]);

        return Inertia::render('Crm/Deals/Index', [
            'deals' => $deals->through(fn (Deal $deal) => $this->serializeDeal($deal)),
            'filters' => $request->only(['search', 'stage', 'owner_id', 'client_id', 'sort', 'direction']),
            'stages' => Deal::STAGES,
            'owners' => $this->ownerQuery()->select('id', 'name')->orderBy('name')->get(),
            'clients' => Client::select('id', 'name', 'company', 'sort_order')->registryOrdered()->limit(500)->get(),
            'can' => $can,
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        $this->authorize('crm.deals.create');

        return Inertia::render('Crm/Deals/Create', $this->formOptions([
            'client_id' => $request->integer('client_id') ?: null,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('crm.deals.create');
        $validated = $this->validatedPayload($request);

        $deal = Deal::create([
            ...$validated,
            'tenant_id' => auth()->user()?->tenant_id,
            'created_by' => auth()->id(),
        ]);

        return redirect()
            ->route('crm.deals.show', $deal)
            ->with('success', 'تم إنشاء الصفقة بنجاح');
    }

    public function show(Request $request, Deal $deal): InertiaResponse
    {
        $this->authorize('crm.deals.view');
        $deal->load(['client:id,name,company,email', 'owner:id,name,email', 'creator:id,name', 'priceQuote:id,quote_number', 'contract:id,contract_number,subject']);

        $can = $this->crudCan($request, [
            'create' => 'crm.deals.create',
            'edit' => 'crm.deals.edit',
            'delete' => 'crm.deals.delete',
        ]);

        return Inertia::render('Crm/Deals/Show', [
            'deal' => $this->serializeDeal($deal, true),
            'can' => $can,
        ]);
    }

    public function edit(Deal $deal): InertiaResponse
    {
        $this->authorize('crm.deals.edit');
        $deal->load(['client:id,name', 'owner:id,name', 'priceQuote:id,quote_number', 'contract:id,contract_number']);

        return Inertia::render('Crm/Deals/Edit', $this->formOptions([
            'deal' => $this->serializeDeal($deal, true),
        ]));
    }

    public function update(Request $request, Deal $deal): RedirectResponse
    {
        $this->authorize('crm.deals.edit');
        $deal->update($this->validatedPayload($request, $deal));

        return redirect()
            ->route('crm.deals.show', $deal)
            ->with('success', 'تم تحديث الصفقة بنجاح');
    }

    public function destroy(Deal $deal): RedirectResponse
    {
        $this->authorize('crm.deals.delete');
        $deal->delete();

        return redirect()
            ->route('crm.deals.index')
            ->with('success', 'تم حذف الصفقة بنجاح');
    }

    private function ownerQuery(): Builder
    {
        return User::query()
            ->where('status', 'active')
            ->when(auth()->user()?->tenant_id, fn ($q, $tenantId) => $q->where('tenant_id', $tenantId));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function formOptions(array $extra = []): array
    {
        return array_merge([
            'clients' => Client::select('id', 'name', 'company', 'sort_order')->registryOrdered()->limit(500)->get(),
            'owners' => $this->ownerQuery()->select('id', 'name', 'email')->orderBy('name')->get(),
            'stages' => Deal::STAGES,
            'quotes' => PriceQuote::query()
                // PriceQuote has no tenant scope; legacy null-tenant rows only via an own-tenant client.
                ->when(auth()->user()?->tenant_id, fn ($q, $tenantId) => $q->where(fn ($w) => $w
                    ->where('tenant_id', $tenantId)
                    ->orWhere(fn ($n) => $n->whereNull('tenant_id')->whereIn('client_id', Client::select('id')))))
                ->select('id', 'quote_number', 'client_id', 'total', 'currency')->orderByDesc('id')->limit(300)->get(),
            'contracts' => Contract::query()->select('id', 'contract_number', 'subject', 'client_id', 'value', 'currency')->orderByDesc('id')->limit(300)->get(),
            'defaultCurrency' => (string) \App\Models\ModuleSetting::get('crm.default_currency', 'EGP'),
        ], $extra);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPayload(Request $request, ?Deal $deal = null): array
    {
        $validated = $request->validateForm([
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'title' => ['required', 'string', 'max:255'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'max:10'],
            'stage' => ['required', 'string', Rule::in(array_keys(Deal::STAGES))],
            'owner_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where(
                fn ($q) => ($tenantId = auth()->user()?->tenant_id) ? $q->where('tenant_id', $tenantId) : $q
            )],
            'expected_close_date' => ['nullable', 'date'],
            'price_quote_id' => ['nullable', 'integer', 'exists:price_quotes,id'],
            'contract_id' => ['nullable', 'integer', 'exists:contracts,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'client_id.required' => 'العميل مطلوب.',
            'title.required' => 'عنوان الصفقة مطلوب.',
            'stage.in' => 'مرحلة الصفقة غير صالحة.',
        ]);

        $clientId = (int) $validated['client_id'];
        $client = Client::findOrFail($clientId);

        // `exists` passes for soft-deleted rows: drop such dead links instead of 404ing.
        if (! empty($validated['price_quote_id']) && PriceQuote::onlyTrashed()->whereKey($validated['price_quote_id'])->exists()) {
            $validated['price_quote_id'] = null;
        }
        if (! empty($validated['contract_id']) && Contract::onlyTrashed()->whereKey($validated['contract_id'])->exists()) {
            $validated['contract_id'] = null;
        }

        if (! empty($validated['price_quote_id'])) {
            // Tenant-scoped: a foreign quote is simply not found.
            $quote = PriceQuote::find((int) $validated['price_quote_id']);
            if (! $quote) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'price_quote_id' => 'عرض السعر غير متاح لهذا المستأجر.',
                ]);
            }
            if ((int) $quote->client_id !== $clientId) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'price_quote_id' => 'عرض السعر يجب أن يخص نفس العميل.',
                ]);
            }
            if ($quote->tenant_id !== null && (int) $quote->tenant_id !== (int) $client->tenant_id) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'price_quote_id' => 'عرض السعر غير متاح لهذا المستأجر.',
                ]);
            }
        }

        if (! empty($validated['contract_id'])) {
            // Tenant-scoped: a foreign contract is simply not found.
            $contract = Contract::find((int) $validated['contract_id']);
            if (! $contract) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'contract_id' => 'العقد غير متاح لهذا المستأجر.',
                ]);
            }
            if ((int) $contract->client_id !== $clientId) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'contract_id' => 'العقد يجب أن يخص نفس العميل.',
                ]);
            }
        }

        return [
            'client_id' => $clientId,
            'title' => $validated['title'],
            'value' => $validated['value'] ?? null,
            'currency' => $validated['currency'],
            'stage' => $validated['stage'],
            'owner_id' => $validated['owner_id'] ?? null,
            'expected_close_date' => $validated['expected_close_date'] ?? null,
            'price_quote_id' => $validated['price_quote_id'] ?? null,
            'contract_id' => $validated['contract_id'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDeal(Deal $deal, bool $detailed = false): array
    {
        $data = [
            'id' => $deal->id,
            'title' => $deal->title,
            'value' => $deal->value !== null ? (float) $deal->value : null,
            'currency' => $deal->currency,
            'stage' => $deal->stage,
            'stage_label' => $deal->stage_label,
            'expected_close_date' => $deal->expected_close_date?->format('Y-m-d'),
            'client_id' => $deal->client_id,
            'owner_id' => $deal->owner_id,
            'price_quote_id' => $deal->price_quote_id,
            'contract_id' => $deal->contract_id,
            'client' => $deal->client ? [
                'id' => $deal->client->id,
                'name' => $deal->client->name,
                'company' => $deal->client->company ?? null,
            ] : null,
            'owner' => $deal->owner ? [
                'id' => $deal->owner->id,
                'name' => $deal->owner->name,
            ] : null,
            'created_at' => $deal->created_at?->format('Y-m-d H:i'),
        ];

        if ($detailed) {
            $data['notes'] = $deal->notes;
            $data['creator'] = $deal->creator ? ['name' => $deal->creator->name] : null;
            $data['price_quote'] = $deal->priceQuote ? [
                'id' => $deal->priceQuote->id,
                'quote_number' => $deal->priceQuote->quote_number,
            ] : null;
            $data['contract'] = $deal->contract ? [
                'id' => $deal->contract->id,
                'contract_number' => $deal->contract->contract_number,
                'subject' => $deal->contract->subject,
            ] : null;
        }

        return $data;
    }
}
