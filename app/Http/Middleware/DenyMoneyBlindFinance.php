<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** عروض الأسعار بالصلاحية وحدها. يحجب العقود والفواتير والمدفوعات عن الأدوار العمياء مالياً (User::isMoneyBlind) بغض النظر عن صلاحياتها. */
class DenyMoneyBlindFinance
{
    private const ROUTE_PATTERN = ['finance.estimates.*', 'finance.invoices.*', 'finance.payments.*', 'finance.client-files.*', 'finance.government-invoices.*', 'work.contracts.*', 'finance.reports.client-statement',
        'finance.client-claims.*', 'finance.subcontractor-claims.*', 'finance.progress-claims.*', 'finance.suppliers.*', 'finance.supplier-invoices.*', 'finance.liabilities.*',
        'finance.treasury.*', 'finance.cheques.*', 'finance.facilities.*', 'finance.guarantees.*', 'finance.letters-of-credit.*', 'finance.bank-instruments.*', 'finance.fiscal-years.*'];

    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->isMoneyBlind() && $request->routeIs(self::ROUTE_PATTERN), 403);

        // المبيعات بعد المعاينة: العميل المتعاقد للعرض فقط
        if (! $request->isMethodSafe() && $request->routeIs('clients.*') && $request->user()?->isSalesOnly()) {
            $client = $request->route('client');
            $client = $client instanceof \App\Models\Client || ! $client ? $client : \App\Models\Client::find($client);
            abort_if($client && $client->isReadOnlyFor($request->user()), 403);
        }

        // من لا يملك «فتح صفحة العميل» لا يدخل صفحات العملاء (مرفقاتها قد تضم عقوداً): يرى المعاينة والخامات من صفحته فقط
        if ($request->user() && $request->user()->hasRestriction('clients.profile.hidden') && $request->routeIs('clients.*')
            // الرفع والملاحظة: الكنترولر يقصرهما على المرحلة التي يمسكها؛ وإعادة التعيين على مدير قسم المرحلة
            && ! $request->routeIs('clients.workflow.start', 'clients.workflow.complete', 'clients.documents.upload', 'clients.workflow.note', 'clients.workflow.fields', 'clients.workflow.reassign', 'clients.boq.*')) {
            abort_unless($request->isMethod('GET') && $request->routeIs('clients.index', 'clients.show'), 403);
            $client = $request->route('client');
            $id = $client instanceof \App\Models\Client ? $client->id : $client;

            return redirect($id ? "/technical-office/{$id}" : '/technical-office');
        }

        // العهد كذلك: من قُيّد عن صفحة العميل لا يدخل صفحاتها
        abort_if($request->user()?->hasRestriction('clients.profile.hidden') && $request->routeIs('custodies.*'), 403);

        return $next($request);
    }
}
