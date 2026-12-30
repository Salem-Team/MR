<?php

namespace App\Services\Finance;

use App\Models\Finance\ChartOfAccount;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** فشل القيد التلقائي يوقف العملية برسالة واضحة بدل أن يمر المستند بلا قيد. */
class LedgerGuard
{
    public static function run(\Closure $post, ?int $tenantId = null): mixed
    {
        try {
            return $post();
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Automatic journal entry failed: '.$e->getMessage(), ['tenant_id' => $tenantId]);

            // شركة لم تُنشئ دليل حسابات أصلاً لا تستخدم المحاسبة بعد: لا نوقف عملها
            if (! ChartOfAccount::withoutGlobalScopes()->whereNull('deleted_at')->when($tenantId, fn ($q) => $q->where(fn ($w) => $w->where('tenant_id', $tenantId)->orWhereNull('tenant_id')))->exists()) {
                return null;
            }

            throw ValidationException::withMessages(['ledger' => 'لم تتم العملية لأن القيد المحاسبي تعذّر إنشاؤه: '.$e->getMessage()]);
        }
    }
}
