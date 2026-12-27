<?php

namespace App\Http\Middleware;

use App\Support\FinanceBranch;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** المقصور على فرعه: قوائمه وأرقامه من فرعه فقط، ولا يفتح ولا يعدّل مستند فرع آخر برابط مباشر. */
class EnforceFinanceBranch
{
    /** بيانات مشتركة بين الفروع. */
    private const SHARED = ['chart_of_accounts', 'account_analyses', 'fiscal_periods', 'suppliers', 'budgets', 'reconciliations'];

    public function handle(Request $request, Closure $next): Response
    {
        $branchId = FinanceBranch::lockedTo($request->user());
        if (! $branchId) {
            return $next($request);
        }
        foreach ($request->route()->parameters() as $model) {
            if ($model instanceof Model && ! in_array($model->getTable(), self::SHARED, true)) {
                abort_unless(FinanceBranch::limit($model->newQuery()->whereKey($model->getKey()), $branchId)->exists(), 403);
            }
        }

        if ($request->isMethodSafe()) {
            return FinanceBranch::viewing($branchId, fn () => $next($request));
        }
        if ($field = FinanceBranch::foreignInput($request, $branchId)) {
            throw ValidationException::withMessages([$field => 'هذا الاختيار تابع لفرع آخر، وصلاحيتك على فرعك فقط']);
        }

        // بلا نطاق عند الحفظ: الترقيم والترحيل يحتاجان كل المستندات
        return $next($request);
    }
}
