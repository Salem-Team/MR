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
     * Create and post journal entry from payment
     * إنشاء وترحيل قيد تلقائي من الدفعة
     */
    public function createEntryFromPayment(Payment $payment): void
    {
        // Only create entry for completed payments
        // إنشاء القيد فقط للدفعات المكتملة
        if ($payment->status !== 'completed') {
            return;
        }

        // Check if entry already exists
        // التحقق من وجود قيد مسبق
        if ($payment->journalEntries()->exists()) {
            return;
        }

        // الفاتورة لازم تكون مرحّلة قبل تسوية ذمتها
        if ($payment->invoice) {
            $this->createEntryFromInvoice($payment->invoice);
        }

        try {
            $entry = $this->journalEntryService->createFromPayment($payment);

            // ترحيل القيد تلقائياً
            // Auto-post the entry
            $userId = auth()->id() ?? $payment->created_by ?? 1;
            $this->journalEntryService->postEntry($entry, $userId);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e; // فترة مغلقة: لا تُبتلع
        } catch (\Exception $e) {
            \Log::error('Failed to create journal entry from payment: '.$e->getMessage(), [
                'payment_id' => $payment->id,
            ]);
        }
    }

    /**
     * Create and post journal entry from expense
     * إنشاء وترحيل قيد تلقائي من المصروف
     */
    public function createEntryFromExpense(Expense $expense): void
    {
        // Only create entry for approved expenses
        // إنشاء القيد فقط للمصروفات الموافق عليها
        if ($expense->status !== 'approved') {
            return;
        }

        // Check if entry already exists
        // التحقق من وجود قيد مسبق
        if ($expense->journalEntries()->exists()) {
            return;
        }

        try {
            $entry = $this->journalEntryService->createFromExpense($expense);

            // ترحيل القيد تلقائياً
            // Auto-post the entry
            $userId = auth()->id() ?? $expense->approved_by ?? $expense->created_by ?? 1;
            $this->journalEntryService->postEntry($entry, $userId);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e; // فترة مغلقة: لا تُبتلع
        } catch (\Exception $e) {
            \Log::error('Failed to create journal entry from expense: '.$e->getMessage(), [
                'expense_id' => $expense->id,
            ]);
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
