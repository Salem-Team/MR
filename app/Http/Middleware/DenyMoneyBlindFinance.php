<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** يحجب عروض الأسعار والعقود والفواتير والمدفوعات عن الأدوار العمياء مالياً (User::isMoneyBlind) بغض النظر عن صلاحياتها. */
class DenyMoneyBlindFinance
{
    private const ROUTE_PATTERN = ['finance.price-quotes.*', 'finance.estimates.*', 'finance.invoices.*', 'finance.payments.*', 'finance.client-files.*', 'finance.government-invoices.*', 'work.contracts.*', 'finance.reports.client-statement'];

    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->isMoneyBlind() && $request->routeIs(self::ROUTE_PATTERN), 403);

        return $next($request);
    }
}
