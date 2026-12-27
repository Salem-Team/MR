<?php

namespace App\Services\Finance;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\JournalEntry;
use Illuminate\Database\Eloquent\Builder;

/** قيد تلقائي من سطرين لإهلاك الأصول وفروقات الجرد. */
abstract class AutoPostingService extends JournalEntryService
{
    /** أول حساب بالكود، وإلا يُنشأ (دفاتر قائمة لم تُزرع بهذه الحسابات). */
    protected function accountOrCreate(?int $tid, string $type, string $code, string $name): ChartOfAccount
    {
        $found = $this->firstMatchingChartAccount(fn (Builder $q) => $q->where('account_type', $type)->where('account_code', 'like', $code.'%'), $tid);
        if ($found) {
            return $found;
        }
        // مجمع الإهلاك حساب أصول طبيعته مدين ليُطرح من الأصول في الميزانية
        if (ChartOfAccount::withoutGlobalScopes()->where('account_code', $code)->exists()) {
            throw new \InvalidArgumentException("يجب إعداد حساب {$name} ({$code}) في دليل الحسابات");
        }

        return ChartOfAccount::create([
            'tenant_id' => $tid, 'account_code' => $code, 'account_name' => $name, 'account_type' => $type,
            'normal_balance' => 'Debit', 'is_active' => true, 'opening_balance' => 0, 'current_balance' => 0,
        ]);
    }

    protected function postPair(array $data, ChartOfAccount $debit, ChartOfAccount $credit, float $amount, ?int $debitCostCenter = null): JournalEntry
    {
        $data += ['entry_type' => 'Adjustment', 'status' => 'draft', 'created_by' => auth()->id() ?? 1];
        $line = ['description' => $data['description']];
        $entry = $this->createEntry($data, [
            $line + ['account_id' => $debit->id, 'cost_center_id' => $debitCostCenter, 'debit_amount' => $amount, 'credit_amount' => 0, 'line_order' => 1],
            $line + ['account_id' => $credit->id, 'debit_amount' => 0, 'credit_amount' => $amount, 'line_order' => 2],
        ]);
        if (! $entry->fiscal_period_id) {
            throw new \InvalidArgumentException('لا توجد فترة محاسبية تغطي تاريخ القيد');
        }
        $this->postEntry($entry, (int) $data['created_by']);

        return $entry;
    }
}
