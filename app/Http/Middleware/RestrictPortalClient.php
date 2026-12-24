<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * حساب العميل لا يصل إلا إلى صفحته وإعدادات حسابه: باقي شاشات النظام لا تفلتر البيانات حسب العميل.
 * قائمة سماح: أي route جديد ممنوع على العميل حتى يُضاف هنا بعد التأكد أنه يعرض بياناته فقط.
 */
class RestrictPortalClient
{
    private const ALLOWED = [
        'clients.show', 'clients.export-client', 'clients.boq.show', 'clients.boq.export',
        'work.projects.index', 'work.projects.show', 'work.contracts.index', 'work.contracts.show', 'work.contracts.print',
        'finance.invoices.index', 'finance.invoices.show', 'finance.reports.client-statement',
        'tickets.index', 'tickets.create', 'tickets.store', 'tickets.show', 'tickets.reply',
        'account.*', 'user-password.*', 'password.*', 'two-factor.*', 'notifications.*', 'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? ($request->bearerToken() ? auth('sanctum')->user() : null);
        if (! $user instanceof User || ! $user->isPortalClient()) {
            return $next($request);
        }

        // مسارات API بلا أسماء: بيانات الحساب نفسه والخروج فقط
        if ($request->routeIs(...self::ALLOWED) || $request->is('api/auth/user', 'api/auth/logout', 'api/v1/auth/user', 'api/v1/auth/logout')) {
            return $next($request);
        }

        $clientId = $user->resolveLinkedClientId();
        if ($clientId !== null && $request->isMethod('GET') && ! $request->expectsJson() && ! $request->is('api/*')) {
            return redirect()->route('clients.show', $clientId);
        }

        abort(403);
    }
}
