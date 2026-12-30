<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePaymentRequest;
use App\Http\Requests\UpdatePaymentRequest;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Client;
use App\Models\Finance\Invoice;
use App\Models\Finance\Payment;
use App\Services\ActionLogService;
use App\Services\NotificationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PaymentController extends Controller
{
    use AuthorizesCrud;

    /**
     * @return array{0:string,1:string}
     */
    private function safeSort(Request $request): array
    {
        $allowed = [
            'id' => 'id',
            'payment_number' => 'payment_number',
            'client_name' => 'client_name',
            'invoice_number' => 'invoice_number',
            'amount' => 'amount',
            'payment_method' => 'payment_method',
            'status' => 'status',
            'payment_date' => 'payment_date',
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
        $this->authorize('finance.payments.view');
        $query = Payment::query()->with(['client:id,name,email', 'invoice:id,invoice_number', 'creator:id,name', 'bankAccount:id,account_name,bank_name']);

        if ($request->has('search') && $request->get('search') !== '') {
            $query->search($request->get('search'));
        }

        if ($request->has('status') && $request->get('status') !== '') {
            $query->ofStatus($request->get('status'));
        }

        if ($request->has('client_id') && $request->get('client_id') !== '') {
            $query->forClient($request->get('client_id'));
        }

        if ($request->has('invoice_id') && $request->get('invoice_id') !== '') {
            $query->forInvoice($request->get('invoice_id'));
        }

        [$sortField, $sortDirection] = $this->safeSort($request);
        $query->orderBy($sortField, $sortDirection);

        $payments = $query->paginate($this->perPage($request, 15))->withQueryString();

        $payments->getCollection()->transform(function ($payment) {
            return [
                'id' => $payment->id,
                'payment_number' => $payment->payment_number,
                'client_id' => $payment->client_id,
                'client_name' => $payment->client_name,
                'invoice_id' => $payment->invoice_id,
                'invoice_number' => $payment->invoice_number,
                'amount' => (float) $payment->amount,
                'currency' => $payment->currency,
                'payment_method' => $payment->payment_method,
                'payment_method_label' => $payment->payment_method_label,
                'bank_account_id' => $payment->bank_account_id,
                'bank_account_name' => $payment->bankAccount?->account_name,
                'status' => $payment->status,
                'payment_date' => $payment->payment_date?->format('Y-m-d'),
                'reference_number' => $payment->reference_number,
                'created_at' => $payment->created_at?->format('Y-m-d') ?? null,
                'created_at_formatted' => $payment->created_at?->format('d/m/Y') ?? null,
            ];
        });

        $stats = Payment::aggregateStatusStats();

        $clients = Client::select('id', 'name', 'email', 'sort_order')->registryOrdered()->get();
        $invoices = Invoice::select('id', 'invoice_number', 'client_name')->orderBy('created_at', 'desc')->limit(100)->get();

        $can = $this->crudCan($request, [
            'create' => 'finance.payments.create',
            'edit' => 'finance.payments.edit',
            'delete' => 'finance.payments.delete',
        ]);

        return Inertia::render('Finance/Payments/Index', [
            'payments' => $payments,
            'stats' => $stats,
            'clients' => $clients,
            'invoices' => $invoices,
            'filters' => $request->only(['search', 'status', 'client_id', 'invoice_id']),
            'can' => $can,
        ]);
    }

    /** حسابات تصلح مقابلاً للتحصيل: كل الدليل النشط عدا البنوك والخزائن. */
    private function counterAccounts(): \Illuminate\Support\Collection
    {
        return \App\Models\Finance\ChartOfAccount::query()->forFinanceContext()->active()->postable()
            ->whereNotIn('id', \App\Models\Finance\BankAccount::whereNotNull('account_id')->select('account_id'))
            ->orderBy('account_code')->get(['id', 'account_code', 'account_name']);
    }

    public function create(): InertiaResponse
    {
        $this->authorize('finance.payments.create');
        $clients = Client::select('id', 'name', 'email', 'phone', 'sort_order')->registryOrdered()->get();
        $invoices = Invoice::select('id', 'invoice_number', 'client_id', 'client_name', 'total', 'currency')
            ->where('status', '!=', 'paid')
            ->withSum(['payments as collected' => fn ($q) => $q->completed()], 'amount')
            ->withSum(['creditNotes as credited' => fn ($q) => $q->where('status', 'applied')], 'amount')
            ->orderBy('created_at', 'desc')
            ->limit(100)
            ->get()
            ->each(fn (Invoice $i) => $i->setAttribute('remaining', round(max(0, (float) $i->total - (float) $i->collected - (float) $i->credited), 2)));

        $bankAccounts = \App\Models\Finance\BankAccount::where('status', 'active')
            ->select('id', 'account_name', 'bank_name', 'account_number', 'balance', 'currency')
            ->orderBy('account_name')
            ->get();

        return Inertia::render('Finance/Payments/Create', [
            'clients' => $clients,
            'invoices' => $invoices,
            'bankAccounts' => $bankAccounts,
            'collectableCustodies' => \App\Models\Custody::collectableOptions(),
            'idempotencyKey' => (string) Str::uuid(),
            'costCenters' => \App\Models\Finance\CostCenter::options(),
            'accounts' => $this->counterAccounts(),
        ]);
    }

    public function store(StorePaymentRequest $request): RedirectResponse
    {
        $this->authorize('finance.payments.create');
        $validated = $request->validated();

        $rawIdem = $validated['idempotency_key'] ?? null;
        $idempotencyKey = is_string($rawIdem) ? trim($rawIdem) : '';
        $idempotencyKey = $idempotencyKey !== '' ? $idempotencyKey : null;
        unset($validated['idempotency_key']);

        $validated['created_by'] = auth()->id();
        if (! empty($validated['invoice_id']) || ! empty($validated['is_advance'])) {
            $validated['counter_account_id'] = null;
        }
        if ($validated['payment_method'] !== 'custody') {
            $validated['custody_id'] = null;
        } else {
            $validated['bank_account_id'] = null;
        }

        if (! empty($validated['invoice_id'])) {
            $invoice = Invoice::find($validated['invoice_id']);
            if ($invoice) {
                $validated['client_id'] = $invoice->client_id;
                $validated['client_name'] = $invoice->client_name;
                $validated['invoice_number'] = $invoice->invoice_number;
            }
        } elseif (! empty($validated['client_id'])) {
            $client = Client::find($validated['client_id']);
            if ($client) {
                $validated['client_name'] = $client->name;
            }
        }

        if ($validated['status'] === 'completed') {
            $validated['processed_at'] = now();
        }

        // Get current fiscal period
        $fiscalPeriod = \App\Models\Finance\FiscalPeriod::getPeriodForDate($validated['payment_date'] ?? now());
        if ($fiscalPeriod) {
            $validated['fiscal_period_id'] = $fiscalPeriod->id;
        }

        if ($idempotencyKey !== null) {
            $validated['idempotency_key'] = $idempotencyKey;
            $existing = Payment::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                ActionLogService::action(
                    'payment_store_idempotent_replay',
                    'finance',
                    'success',
                    ['payment_id' => $existing->id, 'idempotency_key' => $idempotencyKey]
                );

                return redirect()
                    ->route('finance.payments.show', $existing)
                    ->with('info', 'تم تسجيل هذه الدفعة مسبقاً (نفس مفتاح منع التكرار).');
            }
        }

        try {
            // معاملة: رفض أثناء تحديث الفاتورة لا يترك دفعة نصف محفوظة
            $payment = \Illuminate\Support\Facades\DB::transaction(fn () => Payment::create($validated));
        } catch (UniqueConstraintViolationException $e) {
            if ($idempotencyKey === null) {
                throw $e;
            }
            $payment = Payment::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($payment === null) {
                throw $e;
            }

            ActionLogService::action(
                'payment_store_idempotent_replay',
                'finance',
                'success',
                ['payment_id' => $payment->id, 'idempotency_key' => $idempotencyKey]
            );

            return redirect()
                ->route('finance.payments.show', $payment)
                ->with('info', 'تم تسجيل هذه الدفعة مسبقاً.');
        }

        NotificationService::notifyUsersWithPermission(
            'finance.payments.view',
            'success',
            'تم تسجيل دفعة جديدة',
            'دفعة رقم '.$payment->payment_number.' – المبلغ: '.number_format((float) $payment->amount, 2).' '.($payment->currency ?? 'ج.م'),
            route('finance.payments.show', $payment),
            'عرض الدفعة'
        );

        return redirect()
            ->route('finance.payments.show', $payment)
            ->with('success', 'تم إنشاء الدفعة بنجاح');
    }

    public function show(Payment $payment): InertiaResponse
    {
        $this->authorize('finance.payments.view');
        $payment->load(['client:id,name,email,phone', 'invoice:id,invoice_number,total', 'creator:id,name', 'custody:id,code']);

        return Inertia::render('Finance/Payments/Show', [
            'payment' => [
                'id' => $payment->id,
                'payment_number' => $payment->payment_number,
                'client_id' => $payment->client_id,
                'client_name' => $payment->client_name,
                'invoice_id' => $payment->invoice_id,
                'invoice_number' => $payment->invoice_number,
                'amount' => (float) $payment->amount,
                'currency' => $payment->currency,
                'payment_method' => $payment->payment_method,
                'payment_method_label' => $payment->payment_method_label,
                'custody_id' => $payment->custody_id,
                'custody_code' => $payment->custody?->code,
                'status' => $payment->status,
                'status_label' => $payment->status_label,
                'payment_date' => $payment->payment_date?->format('Y-m-d'),
                'reference_number' => $payment->reference_number,
                'transaction_id' => $payment->transaction_id,
                'is_advance' => $payment->is_advance,
                'account_name' => $payment->counterAccount ? $payment->counterAccount->account_code.' - '.$payment->counterAccount->account_name : null,
                'cost_center_id' => $payment->cost_center_id,
                'description' => $payment->description,
                'notes' => $payment->notes,
                'processed_at' => $payment->processed_at?->format('Y-m-d H:i'),
                'created_at' => $payment->created_at?->format('Y-m-d') ?? null,
                'created_at_formatted' => $payment->created_at?->format('d/m/Y') ?? null,
            ],
        ]);
    }

    public function edit(Payment $payment): InertiaResponse
    {
        $this->authorize('finance.payments.edit');
        $clients = Client::select('id', 'name', 'email', 'phone', 'sort_order')->registryOrdered()->get();
        $invoices = Invoice::select('id', 'invoice_number', 'client_id', 'client_name', 'total', 'currency')
            ->orderBy('created_at', 'desc')
            ->limit(100)
            ->get();

        return Inertia::render('Finance/Payments/Edit', [
            'payment' => [
                'id' => $payment->id,
                'payment_number' => $payment->payment_number,
                'invoice_id' => $payment->invoice_id,
                'client_id' => $payment->client_id,
                'client_name' => $payment->client_name,
                'invoice_number' => $payment->invoice_number,
                'amount' => (float) $payment->amount,
                'currency' => $payment->currency,
                'payment_method' => $payment->payment_method,
                'custody_id' => $payment->custody_id,
                'status' => $payment->status,
                'payment_date' => $payment->payment_date?->format('Y-m-d'),
                'reference_number' => $payment->reference_number,
                'transaction_id' => $payment->transaction_id,
                'is_advance' => $payment->is_advance,
                'cost_center_id' => $payment->cost_center_id,
                'counter_account_id' => $payment->counter_account_id,
                'bank_account_id' => $payment->bank_account_id,
                'description' => $payment->description,
                'notes' => $payment->notes,
            ],
            'clients' => $clients,
            'invoices' => $invoices,
            'bankAccounts' => \App\Models\Finance\BankAccount::where('status', 'active')
                ->select('id', 'account_name', 'bank_name', 'currency')
                ->orderBy('account_name')->get(),
            'collectableCustodies' => \App\Models\Custody::collectableOptions(),
            'costCenters' => \App\Models\Finance\CostCenter::options([$payment->cost_center_id]),
            'accounts' => $this->counterAccounts(),
        ]);
    }

    public function update(UpdatePaymentRequest $request, Payment $payment): RedirectResponse
    {
        $this->authorize('finance.payments.edit');
        $validated = $request->validated();
        if (! empty($validated['invoice_id']) || ! empty($validated['is_advance'])) {
            $validated['counter_account_id'] = null;
        }

        if (! empty($validated['invoice_id'])) {
            $invoice = Invoice::find($validated['invoice_id']);
            if ($invoice) {
                $validated['client_id'] = $invoice->client_id;
                $validated['client_name'] = $invoice->client_name;
                $validated['invoice_number'] = $invoice->invoice_number;
            }
        } elseif (! empty($validated['client_id'])) {
            $client = Client::find($validated['client_id']);
            if ($client) {
                $validated['client_name'] = $client->name;
            }
        }

        if ($validated['status'] === 'completed' && $payment->status !== 'completed') {
            $validated['processed_at'] = now();
        }

        // Get current fiscal period
        $fiscalPeriod = \App\Models\Finance\FiscalPeriod::getPeriodForDate($validated['payment_date'] ?? $payment->payment_date ?? now());
        if ($fiscalPeriod) {
            $validated['fiscal_period_id'] = $fiscalPeriod->id;
        }

        if (($validated['payment_method'] ?? null) !== 'custody') {
            $validated['custody_id'] = null;
        } else {
            $validated['bank_account_id'] = null;
        }

        // تحصيل على عهدة (قبل أو بعد التعديل): نمنع لمس عهدة مسواة
        if ($payment->custody_id || $validated['custody_id']) {
            $blocked = \App\Models\Custody::whereIn('id', array_filter([$payment->custody_id, $validated['custody_id']]))
                ->where('status', '!=', \App\Models\Custody::STATUS_APPROVED)->exists();
            if ($blocked) {
                return back()->withErrors(['error' => 'لا يمكن تعديل تحصيل مرتبط بعهدة غير مفتوحة (مسواة أو مغلقة).']);
            }
        }

        // القيد يتبع الدفعة من حدث الحفظ نفسه؛ المعاملة تمنع حفظ دفعة نصف مرحّلة
        \Illuminate\Support\Facades\DB::transaction(fn () => $payment->update($validated));

        return redirect()
            ->route('finance.payments.show', $payment)
            ->with('success', 'تم تحديث الدفعة بنجاح');
    }

    public function destroy(Payment $payment): RedirectResponse
    {
        $this->authorize('finance.payments.delete');
        // تحصيل على عهدة: نعكس قيده ثم نحذف (العهدة المسواة مقفلة)
        if ($payment->custody_id) {
            if ($payment->custody?->status !== \App\Models\Custody::STATUS_APPROVED) {
                return back()->withErrors(['error' => 'لا يمكن حذف تحصيل مرتبط بعهدة غير مفتوحة (مسواة أو مغلقة).']);
            }
            $jes = app(\App\Services\Finance\JournalEntryService::class);
            \Illuminate\Support\Facades\DB::transaction(function () use ($jes, $payment) {
                foreach ($jes->liveEntries('payment', $payment->id) as $entry) {
                    $jes->reversePosted($entry, auth()->id() ?? 1);
                }
                $payment->delete();
            });

            return redirect()->route('finance.payments.index')->with('success', 'تم حذف الدفعة وعكس قيدها');
        }

        // لا يمكن حذف دفعة لها قيد مرحّل (سلامة المحاسبة)
        if (app(\App\Services\Finance\JournalEntryService::class)->liveEntries('payment', $payment->id)->isNotEmpty()) {
            return back()->withErrors(['error' => 'لا يمكن حذف الدفعة لأن لها قيداً مرحّلاً في الدفاتر. يرجى عكس القيد أولاً إن لزم.']);
        }

        $payment->delete();

        return redirect()
            ->route('finance.payments.index')
            ->with('success', 'تم حذف الدفعة بنجاح');
    }
}
