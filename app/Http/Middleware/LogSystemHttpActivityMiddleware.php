<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AuditService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * بعد اكتمال الطلب: تسجيل إجراءات الويب (POST/PUT/PATCH/DELETE) في audit_logs
 * لتظهر في «سجل النظام» (/system-log) مع استثناءات مُعرَّفة في config/audit.php.
 */
class LogSystemHttpActivityMiddleware
{
    private const MUTATING = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('audit.http_activity.enabled', true)) {
            return;
        }

        try {
            if (! auth()->check()) {
                return;
            }
        } catch (\Throwable) {
            // DB down / corrupt SQLite — never fail the response in terminate()
            return;
        }

        if (! in_array($request->method(), self::MUTATING, true)) {
            return;
        }

        if ($this->shouldSkip($request)) {
            return;
        }

        $status = $response->getStatusCode();
        if ($status >= 500) {
            return;
        }

        try {
            $route = $request->route();
            $routeName = $route?->getName();
            $path = '/'.$request->path();

            $newValues = [
                'http_method' => $request->method(),
                'path' => $path,
                'route' => $routeName,
                'status' => $status,
            ];

            $action = 'http_'.strtolower($request->method());

            AuditService::log(
                'web_request',
                0,
                $action,
                null,
                $newValues,
                $this->describe($request, $routeName, $path),
                auth()->id()
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function shouldSkip(Request $request): bool
    {
        $path = $request->path();
        $method = $request->method();
        $name = $request->route()?->getName();

        foreach (config('audit.http_activity.skip_path_substrings', []) as $sub) {
            if ($sub !== '' && str_contains($path, $sub)) {
                return true;
            }
        }

        foreach (config('audit.http_activity.skip_route_names', []) as $skip) {
            if ($name === $skip) {
                return true;
            }
        }

        foreach (config('audit.http_activity.skip_route_name_prefixes', []) as $prefix) {
            if ($name !== null && str_starts_with($name, $prefix)) {
                return true;
            }
        }

        // مكرر مع observers / AuditService في المالية
        if (preg_match('#^finance/journal-entries#', $path) === 1 && $method !== 'GET') {
            return true;
        }
        if (preg_match('#^finance/fiscal-periods#', $path) === 1 && $method !== 'GET') {
            return true;
        }
        if (preg_match('#^finance/chart-of-accounts/.+#', $path) === 1
            && in_array($method, ['PUT', 'PATCH', 'DELETE'], true)) {
            return true;
        }

        return false;
    }

    private function describe(Request $request, ?string $routeName, string $path): string
    {
        if ($routeName) {
            return 'طلب ويب: '.$routeName.' ('.$request->method().')';
        }

        return 'طلب ويب: '.$request->method().' '.$path;
    }
}
