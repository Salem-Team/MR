<?php

namespace App\Services\Finance;

use App\Models\Finance\BankAccount;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** اختيار الحساب البنكي للدفع غير النقدي: الحسابات النشطة المربوطة بحساب في الدليل. */
class BankAccountChoice
{
    public const NON_CASH = ['bank_transfer', 'instapay', 'cheque', 'online', 'credit_card'];

    /** @param  string|null  $kind  bank أو cash (خزائن)، وnull للاثنين */
    public static function linked(?int $tenantId = null, ?string $kind = 'bank'): Collection
    {
        return BankAccount::query()
            ->where('status', 'active')
            ->when($kind, fn ($q) => $q->where('kind', $kind))
            ->whereHas('account', fn ($q) => $q->when($tenantId, fn ($w) => $w->where(fn ($t) => $t->where('tenant_id', $tenantId)->orWhereNull('tenant_id'))))
            ->orderBy('account_name')
            ->with('account')
            ->get(['id', 'account_name', 'bank_name', 'account_id', 'kind', 'currency']);
    }

    /** قائمة الاختيار في النماذج (بلا أرقام حسابات ولا أرصدة). */
    public static function options(): array
    {
        return self::linked()->map(fn ($b) => ['value' => $b->id, 'title' => trim($b->account_name.' - '.$b->bank_name, ' -')])->all();
    }

    /** خزائن وبنوك معاً للنماذج التي تدفع من أي منهما. */
    public static function moneyOptions(): array
    {
        return self::linked(null, null)->map(fn ($b) => [
            'value' => $b->id, 'kind' => $b->kind, 'title' => $b->kind === 'cash' ? 'خزينة: '.$b->account_name : trim($b->account_name.' - '.$b->bank_name, ' -'),
        ])->all();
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

    /** تحصيل لحظي (قسط عقد): الطريقة اختيارية وبدونها نقدي. */
    public static function collectRules(?string $method, string $prefix = ''): array
    {
        return [
            $prefix.'payment_method' => ['nullable', Rule::in(['cash', 'other', ...self::NON_CASH])],
            $prefix.'bank_account_id' => self::paymentRules($method),
        ];
    }

    /** دفعات العملاء: غير النقدي لازم له بنك مربوط بالدليل، وإلا رُحّل القيد على الخزينة. */
    public static function paymentRules(?string $method): array
    {
        $nonCash = in_array($method, self::NON_CASH, true);

        return ['nullable', 'integer', Rule::requiredIf($nonCash), BankAccount::existsInFinanceContextRule()->where('status', 'active'),
            ...($nonCash ? [Rule::in(self::linked()->pluck('id')->all())] : [])];
    }
}
