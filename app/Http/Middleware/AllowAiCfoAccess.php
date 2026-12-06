<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * يسمح بالوصول لصفحات AI CFO: لوحة المالية، التقارير، دليل الحسابات، أو أدوات الذكاء في الإعدادات.
 */
class AllowAiCfoAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (
            Gate::allows('finance.dashboard.view')
            || Gate::allows('settings.ai_brain.view')
            || Gate::allows('finance.reports.view')
            || Gate::allows('finance.chart_of_accounts.view')
        ) {
            return $next($request);
        }

        abort(403, __('Unauthorized.'));
    }
}
