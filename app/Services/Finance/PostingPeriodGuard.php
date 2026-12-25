<?php

namespace App\Services\Finance;

use App\Models\ClientFileInvoicePayment;
use App\Models\Custody;
use App\Models\Finance\CreditNote;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\Payment;
use App\Models\Finance\PettyCash;
use App\Models\Salary;
use App\Models\SalaryAdvanceRequest;
use App\Models\SupplierPayment;
use Illuminate\Database\Eloquent\Model;

/**
 * نقطة واحدة لكل المستندات ذات القيد التلقائي: تُفحص الفترة قبل الحفظ (لا بعده) فلا يُحفظ نصف العملية.
 * القيود نفسها محمية أيضاً في JournalEntry::post.
 */
class PostingPeriodGuard
{
    public static function register(): void
    {
        // [النموذج => [حقل التاريخ, متى يترحّل الآن]]
        $rules = [
            Payment::class => ['payment_date', fn ($m) => $m->status === 'completed' && $m->ledgerChanged()],
            Expense::class => ['expense_date', fn ($m) => in_array($m->status, Expense::LEDGER_STATUSES, true) && $m->ledgerChanged()],
            SupplierPayment::class => ['payment_date', fn ($m) => self::changed($m, ['amount', 'payment_date', 'payment_method', 'bank_account_id'])],
            ClientFileInvoicePayment::class => ['payment_date', fn ($m) => self::changed($m, ['amount', 'payment_date'])],
            Salary::class => ['payment_date', fn ($m) => $m->status === 'paid' && self::changed($m, ['status'])],
            Invoice::class => ['invoice_date', fn ($m) => self::issues($m)],
            // هذه تترحّل بتاريخ اليوم
            Custody::class => [null, fn ($m) => $m->status === 'approved' && self::changed($m, ['status'])],
            PettyCash::class => [null, fn ($m) => $m->status === 'reimbursed' && self::changed($m, ['status'])],
            SalaryAdvanceRequest::class => [null, fn ($m) => in_array($m->status, ['disbursed', 'repaid'], true) && self::changed($m, ['status', 'remaining_balance'])],
            CreditNote::class => ['issue_date', fn ($m) => $m->status === 'applied' && self::changed($m, ['status'])],
        ];

        foreach ($rules as $class => [$field, $posts]) {
            $class::saving(function (Model $model) use ($field, $posts) {
                if ($posts($model)) {
                    FiscalPeriod::assertOpenFor($field ? $model->{$field} : now(), $field ?? 'error');
                }
            });

            // ومستند مؤرَّخ في فترة مغلقة لا يُحذف
            if ($field) {
                $class::deleting(function (Model $model) use ($field) {
                    $date = $model->{$field};
                    if ($date && FiscalPeriod::getPeriodForDate($date)?->isLocked()) {
                        FiscalPeriod::assertOpenFor($date);
                    }
                });
            }
        }
    }

    private static function changed(Model $model, array $fields): bool
    {
        return ! $model->exists || $model->isDirty($fields);
    }

    /** فاتورة تصبح مُصدَرة أو تتغير قيمتها/تاريخها (تحصيلها لاحقاً لا يعيد الترحيل). */
    private static function issues(Invoice $invoice): bool
    {
        $issued = ['sent', 'paid', 'partially_paid', 'overdue'];
        if (! in_array($invoice->status, $issued, true) || (float) $invoice->total <= 0) {
            return false;
        }

        return ! $invoice->exists || $invoice->isDirty(['total', 'invoice_date'])
            || ($invoice->isDirty('status') && ! in_array($invoice->getOriginal('status'), $issued, true));
    }
}
