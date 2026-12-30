<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Client;
use App\Models\ClientFile;
use App\Models\ClientFileInvoice;
use App\Models\ClientFileInvoicePayment;
use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ClientFileInvoiceController extends Controller
{
    use AuthorizesCrud;

    /**
     * قائمة فواتير الملف مع ملخص العهد والموظفين
     */
    public function index(ClientFile $clientFile): InertiaResponse
    {
        $this->authorize('finance.client_files.view');

        $clientFile->load(['client:id,name,company,email,phone', 'fileInvoices.creator', 'fileInvoices.payments']);

        $employeeSummary = $this->buildEmployeeSummary($clientFile);
        $totals          = $this->buildCustodyTotals($clientFile);
        $profitability   = $this->buildProfitability($clientFile);

        return Inertia::render('Finance/ClientFiles/Invoices/Index', [
            'clientFile'      => $clientFile,
            'invoices'        => $clientFile->fileInvoices->map(fn ($inv) => $this->serializeInvoice($inv)),
            'employeeSummary' => $employeeSummary,
            'totals'          => $totals,
            'profitability'   => $profitability,
            'collectableCustodies' => Custody::collectableOptions(),
            'costCenters'          => \App\Models\Finance\CostCenter::options(),
        ]);
    }

    /**
     * نموذج إنشاء فاتورة جديدة
     */
    public function create(ClientFile $clientFile): InertiaResponse
    {
        $this->authorize('finance.client_files.edit');

        $clientFile->load(['client:id,name,company,email,phone']);
        $totals          = $this->buildCustodyTotals($clientFile);
        $employeeSummary = $this->buildEmployeeSummary($clientFile);

        return Inertia::render('Finance/ClientFiles/Invoices/Create', [
            'clientFile'            => $clientFile,
            'totals'                => $totals,
            'employeeSummary'       => $employeeSummary,
            'suggestedFeesTotal'    => $totals['unbilled_fees'],
            'suggestedHonorariumTotal' => (float) ($clientFile->honorarium_amount ?? 0),
        ]);
    }

    /**
     * حفظ الفاتورة
     */
    public function store(Request $request, ClientFile $clientFile): RedirectResponse
    {
        $this->authorize('finance.client_files.edit');

        $validated = $request->validate([
            'fees_total'       => 'required|numeric|min:0',
            'honorarium_total' => 'required|numeric|min:0',
            'invoice_date'     => 'required|date',
            'due_date'         => 'nullable|date|after_or_equal:invoice_date',
            'notes'            => 'nullable|string|max:1000',
            'status'           => 'nullable|in:draft,sent,paid,partially_paid,cancelled',
        ]);

        $validated['client_file_id'] = $clientFile->id;
        $validated['created_by']     = Auth::id();
        $validated['status']         = $validated['status'] ?? ClientFileInvoice::STATUS_DRAFT;

        DB::beginTransaction();
        try {
            $invoice = ClientFileInvoice::create($validated);
            DB::commit();
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->withErrors(['error' => 'فشل إنشاء الفاتورة: '.$e->getMessage()]);
        }

        return redirect()
            ->route('finance.client-files.invoices.index', $clientFile)
            ->with('success', 'تم إنشاء الفاتورة رقم '.$invoice->invoice_number.' بنجاح.');
    }

    /**
     * تسجيل دفعة على فاتورة
     */
    public function storePayment(Request $request, ClientFile $clientFile, ClientFileInvoice $invoice): RedirectResponse
    {
        $this->authorize('finance.client_files.edit');

        if ($invoice->client_file_id !== $clientFile->id) {
            abort(404);
        }
        if ($invoice->status === ClientFileInvoice::STATUS_CANCELLED) {
            return back()->withErrors(['error' => 'لا يمكن تسجيل دفعة على فاتورة ملغاة.']);
        }

        $remaining = (float) $invoice->total_amount - (float) $invoice->paid_amount;
        $validated = $request->validate([
            'amount'           => "required|numeric|min:0.01|max:{$remaining}",
            'payment_date'     => 'required|date',
            'payment_method'   => 'required|in:cash,bank_transfer,instapay,cheque,online,custody,other',
            'bank_account_id' => \App\Services\Finance\BankAccountChoice::rules($request->input('payment_method')),
            'custody_id'       => ['required_if:payment_method,custody', 'nullable', 'integer', Custody::collectableRule()],
            'reference_number' => 'nullable|string|max:100',
            'notes'            => 'nullable|string|max:500',
            'cost_center_id'   => [
                \Illuminate\Validation\Rule::requiredIf(fn () => \App\Models\Finance\CostCenter::collectionNeedsChoice(null, $clientFile->client_id)),
                'nullable', \App\Models\Finance\CostCenter::existsRule(),
            ],
        ], ['cost_center_id.required' => 'للعميل أكثر من مشروع؛ اختر المشروع (مركز التكلفة).']);

        DB::beginTransaction();
        try {
            $payment = ClientFileInvoicePayment::create([
                'client_file_invoice_id' => $invoice->id,
                'client_file_id'         => $clientFile->id,
                'amount'                 => $validated['amount'],
                'payment_date'           => $validated['payment_date'],
                'payment_method'         => $validated['payment_method'],
                'bank_account_id'        => $validated['bank_account_id'] ?? null,
                'custody_id'             => $validated['payment_method'] === 'custody' ? $validated['custody_id'] : null,
                'reference_number'       => $validated['reference_number'] ?? null,
                'notes'                  => $validated['notes'] ?? null,
                'created_by'             => Auth::id(),
                'cost_center_id'         => $validated['cost_center_id'] ?? null,
            ]);

            // إنشاء قيد محاسبي مرجعي
            $journalId = $this->createPaymentJournalEntry($invoice, $payment);
            if ($journalId) {
                $payment->updateQuietly(['journal_entry_id' => $journalId]);
            }

            DB::commit();
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل تسجيل الدفعة: '.$e->getMessage()]);
        }

        return back()->with('success', 'تم تسجيل دفعة بمبلغ '.number_format((float) $validated['amount'], 2).' ج.م بنجاح.');
    }

    /**
     * حذف دفعة
     */
    public function destroyPayment(ClientFile $clientFile, ClientFileInvoice $invoice, ClientFileInvoicePayment $payment): RedirectResponse
    {
        $this->authorize('finance.client_files.delete');

        if ($invoice->client_file_id !== $clientFile->id || $payment->client_file_invoice_id !== $invoice->id) {
            abort(404);
        }

        if ($payment->custody?->status === Custody::STATUS_SETTLED) {
            return back()->withErrors(['error' => 'لا يمكن حذف تحصيل على عهدة مسواة.']);
        }

        DB::beginTransaction();
        try {
            $this->reversePaymentEntries($payment);
            $payment->delete();
            DB::commit();
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'فشل حذف الدفعة.']);
        }

        return back()->with('success', 'تم حذف الدفعة.');
    }

    /**
     * تعديل الفاتورة
     */
    public function update(Request $request, ClientFile $clientFile, ClientFileInvoice $invoice): RedirectResponse
    {
        $this->authorize('finance.client_files.edit');

        if ($invoice->client_file_id !== $clientFile->id) {
            abort(404);
        }

        $validated = $request->validate([
            'fees_total' => 'required|numeric|min:0',
            'honorarium_total' => 'required|numeric|min:0',
            'invoice_date' => 'required|date',
            'due_date' => 'nullable|date|after_or_equal:invoice_date',
            'notes' => 'nullable|string|max:1000',
            'status' => 'required|in:draft,sent,paid,cancelled',
        ]);

        $invoice->update($validated);

        return back()->with('success', 'تم تحديث الفاتورة بنجاح.');
    }

    /**
     * حذف الفاتورة
     */
    public function destroy(ClientFile $clientFile, ClientFileInvoice $invoice): RedirectResponse
    {
        $this->authorize('finance.client_files.delete');

        if ($invoice->client_file_id !== $clientFile->id) {
            abort(404);
        }

        DB::transaction(function () use ($invoice) {
            $invoice->payments->each(fn ($p) => $this->reversePaymentEntries($p));
            $invoice->delete();
        });

        return back()->with('success', 'تم حذف الفاتورة.');
    }

    /**
     * تحديث الأتعاب على الملف (سوبر أدمن والمخوّلون فقط)
     */
    public function updateHonorarium(Request $request, ClientFile $clientFile): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        if (! $user->isSuperAdminOrAdmin() && ! $user->hasPermission('finance.client_files.set_honorarium')) {
            abort(403, 'ليس لديك صلاحية تحديد الأتعاب.');
        }

        $validated = $request->validate([
            'honorarium_amount' => 'required|numeric|min:0',
            'honorarium_notes' => 'nullable|string|max:500',
        ]);

        $clientFile->update([
            'honorarium_amount' => $validated['honorarium_amount'],
            'honorarium_notes' => $validated['honorarium_notes'] ?? null,
            'honorarium_set_by' => $user->name,
            'honorarium_set_at' => now(),
            'honorarium_set_by_user_id' => $user->id,
        ]);

        return back()->with('success', 'تم تحديث الأتعاب بنجاح.');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function serializeInvoice(ClientFileInvoice $inv): array
    {
        return [
            'id'               => $inv->id,
            'invoice_number'   => $inv->invoice_number,
            'fees_total'       => (float) $inv->fees_total,
            'honorarium_total' => (float) $inv->honorarium_total,
            'total_amount'     => (float) $inv->total_amount,
            'paid_amount'      => (float) $inv->paid_amount,
            'remaining_amount' => (float) $inv->remaining_amount,
            'payment_percent'  => (int) $inv->payment_percent,
            'status'           => $inv->status,
            'status_label'     => $inv->status_label,
            'status_color'     => $inv->status_color,
            'invoice_date'     => $inv->invoice_date?->format('Y-m-d'),
            'due_date'         => $inv->due_date?->format('Y-m-d'),
            'notes'            => $inv->notes,
            'created_by_name'  => $inv->creator?->name ?? '—',
            'payments'         => $inv->payments->map(fn ($p) => [
                'id'               => $p->id,
                'payment_number'   => $p->payment_number,
                'amount'           => (float) $p->amount,
                'payment_date'     => $p->payment_date?->format('Y-m-d'),
                'payment_method'   => $p->payment_method,
                'method_label'     => $p->method_label,
                'reference_number' => $p->reference_number,
                'notes'            => $p->notes,
                'created_by_name'  => $p->creator?->name ?? '—',
            ])->values(),
        ];
    }

    private function buildProfitability(ClientFile $clientFile): array
    {
        $invoices    = $clientFile->fileInvoices;
        $active      = $invoices->whereNotIn('status', [ClientFileInvoice::STATUS_CANCELLED]);

        $totalBilled      = $active->sum('total_amount');
        $totalFeeBilled   = $active->sum('fees_total');
        $totalHonBilled   = $active->sum('honorarium_total');
        $totalCollected   = $active->sum('paid_amount');
        $totalRemaining   = $active->sum(fn ($i) => max(0, $i->total_amount - $i->paid_amount));

        // التكاليف الفعلية = مصروفات العهد من هذا الملف
        $totalCosts       = (float) CustodyExpense::whereHas('custody', fn ($q) => $q->where('client_file_id', $clientFile->id))
            ->whereNull('custody_expenses.deleted_at')
            ->where('custody_expenses.status', 'approved')
            ->sum('amount');

        $grossProfit  = $totalHonBilled;          // الأتعاب المُفوترة هي الربح الإجمالي
        $netProfit    = $totalCollected - $totalCosts;  // المحصّل ناقص التكاليف
        $margin       = $totalBilled > 0 ? round(($grossProfit / $totalBilled) * 100, 1) : 0;

        return [
            'total_billed'     => round($totalBilled, 2),
            'total_fees_billed'=> round($totalFeeBilled, 2),
            'total_hon_billed' => round($totalHonBilled, 2),
            'total_collected'  => round($totalCollected, 2),
            'total_remaining'  => round($totalRemaining, 2),
            'total_costs'      => round($totalCosts, 2),
            'gross_profit'     => round($grossProfit, 2),
            'net_profit'       => round($netProfit, 2),
            'margin_percent'   => $margin,
            'collection_rate'  => $totalBilled > 0 ? round(($totalCollected / $totalBilled) * 100, 1) : 0,
        ];
    }

    private function reversePaymentEntries(ClientFileInvoicePayment $payment): void
    {
        $service = app(\App\Services\Finance\JournalEntryService::class);
        $service->liveEntries('client_file_invoice_payment', $payment->id)
            ->each(fn ($entry) => $service->reversePosted($entry, Auth::id()));
    }

    /**
     * إنشاء قيد محاسبي بسيط عند تسجيل الدفعة.
     */
    private function createPaymentJournalEntry(ClientFileInvoice $invoice, ClientFileInvoicePayment $payment): ?int
    {
        return \App\Services\Finance\LedgerGuard::run(function () use ($invoice, $payment) {
            $service = app(\App\Services\Finance\JournalEntryService::class);
            $entry = $service->createFromClientFilePayment($invoice, $payment);
            $service->postEntry($entry, $payment->created_by ?? Auth::id());

            return $entry->id;
        }, $payment->tenant_id);
    }

    private function buildEmployeeSummary(ClientFile $clientFile): array
    {
        $custodies = Custody::with(['employee:id,name,email', 'expenses'])
            ->where('client_file_id', $clientFile->id)
            ->get();

        $summary = [];
        foreach ($custodies as $custody) {
            $empId = $custody->employee_id;
            if (! isset($summary[$empId])) {
                $summary[$empId] = [
                    'employee_id' => $empId,
                    'employee_name' => $custody->employee?->name ?? 'غير محدد',
                    'employee_email' => $custody->employee?->email ?? '',
                    'total_fees' => 0.0,
                    'total_expenses' => 0.0,
                    'total_amount' => 0.0,
                    'custodies' => [],
                ];
            }
            $fees = (float) $custody->expenses->where('type', 'fees')->sum('amount');
            $expenses = (float) $custody->expenses->where('type', 'expenses')->sum('amount');
            $summary[$empId]['total_fees'] += $fees;
            $summary[$empId]['total_expenses'] += $expenses;
            $summary[$empId]['total_amount'] += $fees + $expenses;
            $summary[$empId]['custodies'][] = [
                'id' => $custody->id,
                'code' => $custody->code,
                'amount' => (float) $custody->amount,
                'total_expenses' => (float) $custody->total_expenses,
                'status' => $custody->status,
                'status_label' => $custody->status_label,
                'fees' => $fees,
                'expenses' => $expenses,
            ];
        }

        return array_values($summary);
    }

    private function buildCustodyTotals(ClientFile $clientFile): array
    {
        $expenses = CustodyExpense::whereHas('custody', fn ($q) => $q->where('client_file_id', $clientFile->id))
            ->whereNull('custody_expenses.deleted_at')
            ->where('custody_expenses.status', 'approved')
            ->select('type', DB::raw('SUM(amount) as total'))
            ->groupBy('type')
            ->pluck('total', 'type');

        $totalFees = (float) ($expenses['fees'] ?? 0);
        $totalExpenses = (float) ($expenses['expenses'] ?? 0);

        $billedFees = (float) ClientFileInvoice::where('client_file_id', $clientFile->id)
            ->whereNotIn('status', [ClientFileInvoice::STATUS_CANCELLED])
            ->sum('fees_total');

        $billedHonorarium = (float) ClientFileInvoice::where('client_file_id', $clientFile->id)
            ->whereNotIn('status', [ClientFileInvoice::STATUS_CANCELLED])
            ->sum('honorarium_total');

        return [
            'total_fees' => $totalFees,
            'total_expenses' => $totalExpenses,
            'total_custody_amount' => $totalFees + $totalExpenses,
            'honorarium_amount' => (float) ($clientFile->honorarium_amount ?? 0),
            'billed_fees' => $billedFees,
            'billed_honorarium' => $billedHonorarium,
            'unbilled_fees' => max(0, $totalFees - $billedFees),
            'unbilled_honorarium' => max(0, (float) ($clientFile->honorarium_amount ?? 0) - $billedHonorarium),
            'grand_total' => $totalFees + $totalExpenses + (float) ($clientFile->honorarium_amount ?? 0),
        ];
    }
}
