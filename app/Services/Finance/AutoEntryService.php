<?php

namespace App\Services\Finance;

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

        try {
            $userId = auth()->id() ?? $invoice->created_by ?? 1;
            $live = $this->journalEntryService->liveEntries('invoice', $invoice->id);

            if ($issued && $live->count() === 1 && abs((float) $live->first()->total_debit - (float) $invoice->total) < 0.01) {
                return;
            }
            $live->each(fn ($entry) => $this->journalEntryService->reversePosted($entry, $userId));

            if ($issued) {
                $this->journalEntryService->postEntry($this->journalEntryService->createFromInvoice($invoice), $userId);
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e; // فترة مغلقة: لا تُبتلع
        } catch (\Exception $e) {
            \Log::error('Failed to create journal entry from invoice: '.$e->getMessage(), [
                'invoice_id' => $invoice->id,
            ]);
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
    public function createEntryFromExpense(Expense $expense, bool $changed = false): void
    {
        $this->sync('expense', $expense, in_array($expense->status, Expense::LEDGER_STATUSES, true), $changed, function () use ($expense) {
            $expense->load('account', 'bankAccount');

            return $this->journalEntryService->createFromExpense($expense);
        });
    }

    /** يعكس القيود الحية للمستند ثم يرحّل قيداً جديداً إن كان يستحق، كوحدة واحدة. */
    private function sync(string $type, Payment|Expense $document, bool $due, bool $changed, \Closure $make): void
    {
        $due = $due && ! $document->trashed() && (float) $document->amount > 0;
        $live = $this->journalEntryService->liveEntries($type, $document->id);

        if ($live->isNotEmpty() ? ($due && ! $changed) : (! $due || $document->journalEntries()->where('status', 'draft')->exists())) {
            return;
        }

        try {
            $userId = auth()->id() ?? $document->approved_by ?? $document->created_by ?? 1;
            \DB::transaction(function () use ($live, $due, $make, $userId) {
                $live->each(fn ($entry) => $this->journalEntryService->reversePosted($entry, $userId));
                if ($due) {
                    $this->journalEntryService->postEntry($make(), $userId);
                }
            });
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e; // فترة مغلقة: لا تُبتلع
        } catch (\Exception $e) {
            \Log::error("Failed to sync journal entry from {$type}: ".$e->getMessage(), ["{$type}_id" => $document->id]);
        }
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

        try {
            $entry = $this->journalEntryService->createFromPayroll($salary);

            // ترحيل القيد تلقائياً
            // Auto-post the entry
            $userId = auth()->id() ?? $salary->created_by ?? 1;
            $this->journalEntryService->postEntry($entry, $userId);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e; // فترة مغلقة: لا تُبتلع
        } catch (\Exception $e) {
            \Log::error('Failed to create journal entry from payroll: '.$e->getMessage(), [
                'salary_id' => $salary->id,
            ]);
        }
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
        try {
            $entry = $this->journalEntryService->createFromPettyCash($pettyCash);
            $userId = auth()->id() ?? $pettyCash->reimbursed_by ?? $pettyCash->created_by ?? 1;
            $this->journalEntryService->postEntry($entry, $userId);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e; // فترة مغلقة: لا تُبتلع
        } catch (\Exception $e) {
            \Log::error('Failed to create journal entry from petty cash: '.$e->getMessage(), [
                'petty_cash_id' => $pettyCash->id,
            ]);
        }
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
        try {
            $entry = $this->journalEntryService->createFromSalaryAdvance($request);
            $userId = auth()->id() ?? 1;
            $this->journalEntryService->postEntry($entry, $userId);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e; // فترة مغلقة: لا تُبتلع
        } catch (\Exception $e) {
            \Log::error('Failed to create journal entry from salary advance: '.$e->getMessage(), [
                'salary_advance_request_id' => $request->id,
            ]);
        }
    }
}
