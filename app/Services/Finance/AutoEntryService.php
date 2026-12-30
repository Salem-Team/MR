<?php

namespace App\Services\Finance;

use App\Models\Finance\CreditNote;
use App\Models\Finance\Expense;
use App\Models\Finance\Invoice;
use App\Models\Finance\Payment;
use App\Models\Finance\PettyCash;
use App\Models\SalaryAdvanceRequest;

class AutoEntryService
{
    protected JournalEntryService $journalEntryService;

    public function __construct(JournalEntryService $journalEntryService)
    {
        $this->journalEntryService = $journalEntryService;
    }

    /**
     * مزامنة قيد الفاتورة مع حالتها: الفاتورة المصدَرة إيراد، وتعديلها أو إلغاؤها يعكس القيد القديم.
     */
    public function createEntryFromInvoice(Invoice $invoice): void
    {
        $issued = ! $invoice->trashed() && (float) $invoice->total > 0
            && in_array($invoice->status, ['sent', 'paid', 'partially_paid', 'overdue'], true);

        LedgerGuard::run(function () use ($invoice, $issued) {
            $userId = auth()->id() ?? $invoice->created_by ?? 1;
            $live = $this->journalEntryService->liveEntries('invoice', $invoice->id);

            if ($issued && $live->count() === 1 && ! $invoice->wasChanged(['tax_amount', 'cost_center_id', 'project_id', 'client_id', 'invoice_date'])
                && abs((float) $live->first()->total_debit - $invoice->toEgp($invoice->total) - $invoice->toEgp($invoice->retention_amount)) < 0.01) {
                return;
            }
            \DB::transaction(function () use ($invoice, $issued, $live, $userId) {
                $live->each(fn ($entry) => $this->journalEntryService->reversePosted($entry, $userId, onOriginalDate: $issued));

                if ($issued) {
                    $this->journalEntryService->postEntry($this->journalEntryService->createFromInvoice($invoice), $userId);
                }
            });
        }, $invoice->tenant_id);
    }

    /** تغيّر سعر الفاتورة: دفعاتها وإشعاراتها تسدد ذمتها بالسعر الجديد، فيُعاد ترحيلها. */
    public function repostInvoiceSettlements(Invoice $invoice): void
    {
        foreach ($invoice->payments()->completed()->get() as $payment) {
            $this->createEntryFromPayment($payment, true);
        }
        foreach ($invoice->creditNotes()->get() as $note) {
            $note->update(['exchange_rate' => $invoice->exchange_rate]);
            $live = $this->journalEntryService->liveEntries(CreditNote::class, $note->id);
            if ($live->isEmpty()) {
                continue;
            }
            LedgerGuard::run(fn () => \DB::transaction(function () use ($note, $live, $invoice) {
                $userId = auth()->id() ?? $invoice->created_by ?? 1;
                $live->each(fn ($entry) => $this->journalEntryService->reversePosted($entry, $userId, onOriginalDate: true));
                $this->journalEntryService->postEntry($this->journalEntryService->createFromCreditNote($note), $userId);
            }), $note->tenant_id);
        }
    }

    /**
     * مزامنة قيد الدفعة مع حالتها: المكتملة لها قيد واحد حي، وتعديلها أو التراجع عنها يعكس القيد القديم.
     *
     * @param  bool  $changed  تغيّر ما يخص الدفاتر، فيُعاد القيد حتى لو كان موجوداً
     */
    public function createEntryFromPayment(Payment $payment, bool $changed = false): void
    {
        $this->sync('payment', $payment, $payment->status === 'completed', $changed, function () use ($payment) {
            // الفاتورة لازم تكون مرحّلة قبل تسوية ذمتها
            $payment->load('invoice', 'bankAccount');
            if ($payment->invoice) {
                $this->createEntryFromInvoice($payment->invoice);
            }

            return $this->journalEntryService->createFromPayment($payment);
        });
    }

    /**
     * مزامنة قيد المصروف مع حالته: المعتمد أو المدفوع له قيد واحد حي، وتعديله أو رفضه يعكس القيد القديم.
     *
     * @param  bool  $changed  تغيّر ما يخص الدفاتر، فيُعاد القيد حتى لو كان موجوداً
     */
    public function createEntryFromExpense(Expense $expense, bool $changed = false, bool $paymentChanged = false): void
    {
        $this->sync('expense', $expense, in_array($expense->status, Expense::LEDGER_STATUSES, true), $changed, function () use ($expense) {
            $expense->load('account', 'bankAccount');

            return $this->journalEntryService->createFromExpense($expense);
        });
        // مصروف المورد المدفوع له قيد ثانٍ: من ذمة المورد إلى النقدية/البنك
        $this->sync('expense_payment', $expense, $expense->status === 'paid' && $expense->supplier_id !== null, $paymentChanged,
            fn () => $this->journalEntryService->createFromExpensePayment($expense));
    }

    /** يعكس القيود الحية للمستند ثم يرحّل قيداً جديداً إن كان يستحق، كوحدة واحدة. */
    private function sync(string $type, Payment|Expense $document, bool $due, bool $changed, \Closure $make): void
    {
        $due = $due && ! $document->trashed() && (float) $document->amount > 0;
        $live = $this->journalEntryService->liveEntries($type, $document->id);

        if ($live->isNotEmpty() ? ($due && ! $changed) : (! $due || $document->journalEntries()->where('status', 'draft')->exists())) {
            return;
        }

        LedgerGuard::run(function () use ($live, $due, $make, $document) {
            $userId = auth()->id() ?? $document->approved_by ?? $document->created_by ?? 1;
            \DB::transaction(function () use ($live, $due, $make, $userId) {
                $live->each(fn ($entry) => $this->journalEntryService->reversePosted($entry, $userId, onOriginalDate: $due));
                if ($due) {
                    $this->journalEntryService->postEntry($make(), $userId);
                }
            });
        }, $document->tenant_id);
    }

    /**
     * Create and post journal entry from payroll
     * إنشاء وترحيل قيد تلقائي من الراتب
     */
    public function createEntryFromPayroll(\App\Models\Salary $salary): void
    {
        // Only create entry for paid salaries
        // إنشاء القيد فقط للرواتب المدفوعة
        if ($salary->status !== 'paid') {
            return;
        }

        // Check if entry already exists
        // التحقق من وجود قيد مسبق
        if ($salary->journalEntries()->exists()) {
            return;
        }

        LedgerGuard::run(fn () => \DB::transaction(function () use ($salary) {
            if ($entry = $this->journalEntryService->createFromPayroll($salary)) {
                $this->journalEntryService->postEntry($entry, auth()->id() ?? $salary->created_by ?? 1);
            }
        }), $salary->tenant_id);
    }

    /**
     * Create and post journal entry from petty cash when reimbursed.
     * إنشاء وترحيل قيد تلقائي من مصروف النثريات عند السداد
     */
    public function createEntryFromPettyCash(PettyCash $pettyCash): void
    {
        if ($pettyCash->status !== 'reimbursed') {
            return;
        }
        if ($pettyCash->journalEntries()->exists()) {
            return;
        }
        LedgerGuard::run(fn () => \DB::transaction(function () use ($pettyCash) {
            $entry = $this->journalEntryService->createFromPettyCash($pettyCash);
            $this->journalEntryService->postEntry($entry, auth()->id() ?? $pettyCash->reimbursed_by ?? $pettyCash->created_by ?? 1);
        }), $pettyCash->tenant_id);
    }

    /**
     * Create and post journal entry from salary advance when disbursed.
     * إنشاء وترحيل قيد تلقائي من سلفة الراتب عند الصرف
     */
    public function createEntryFromSalaryAdvance(SalaryAdvanceRequest $request): void
    {
        if ($request->status !== 'disbursed') {
            return;
        }
        if ($request->journalEntries()->exists()) {
            return;
        }
        LedgerGuard::run(fn () => \DB::transaction(function () use ($request) {
            $entry = $this->journalEntryService->createFromSalaryAdvance($request);
            $this->journalEntryService->postEntry($entry, auth()->id() ?? 1);
        }), $request->tenant_id);
    }
}
