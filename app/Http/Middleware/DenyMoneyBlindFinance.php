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

        // المكتب الفني لا يدخل صفحات العملاء (مرفقاتها قد تضم عقوداً): يرى المعاينة والخامات من صفحته فقط
        if ($request->user()?->role === 'technical_office' && $request->routeIs('clients.*')
            && ! $request->routeIs('clients.workflow.start', 'clients.workflow.complete')) {
            abort_unless($request->isMethod('GET') && $request->routeIs('clients.index', 'clients.show'), 403);
            $client = $request->route('client');
            $id = $client instanceof \App\Models\Client ? $client->id : $client;

            return redirect($id ? "/technical-office/{$id}" : '/technical-office');
        }

        abort_if($request->user()?->role === 'technical_office' && $request->routeIs('custodies.*'), 403);

        return $next($request);
    }
}
