<?php

namespace App\Services\Finance;

use App\Models\Finance\BankAccount;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** اختيار الحساب البنكي للدفع غير النقدي: الحسابات النشطة المربوطة بحساب في الدليل. */
class BankAccountChoice
{
    public const NON_CASH = ['bank_transfer', 'instapay', 'cheque', 'online', 'credit_card'];

    public static function linked(?int $tenantId = null): Collection
    {
        return BankAccount::query()
            ->where('status', 'active')
            ->whereHas('account', fn ($q) => $q->when($tenantId, fn ($w) => $w->where(fn ($t) => $t->where('tenant_id', $tenantId)->orWhereNull('tenant_id'))))
            ->orderBy('account_name')
            ->with('account')
            ->get(['id', 'account_name', 'bank_name', 'account_id']);
    }

    /** قائمة الاختيار في النماذج (بلا أرقام حسابات ولا أرصدة). */
    public static function options(): array
    {
        return self::linked()->map(fn ($b) => ['value' => $b->id, 'title' => trim($b->account_name.' - '.$b->bank_name, ' -')])->all();
    }

    /** اختيار البنك لحظة الصرف (اختياري؛ القيد يرفض لو لزم ولم يُحدد). */
    public static function payRules(): array
    {
        return ['nullable', 'integer', Rule::in(self::linked()->pluck('id')->all())];
    }

    /** إجباري فقط لو الدفع غير نقدي وهناك أكثر من حساب (الحساب الوحيد يُستخدم تلقائياً). */
    public static function rules(?string $method): array
    {
        $ids = self::linked()->pluck('id');

        return ['nullable', 'integer', Rule::requiredIf(in_array($method, self::NON_CASH, true) && $ids->count() > 1), Rule::in($ids->all())];
    }
}
