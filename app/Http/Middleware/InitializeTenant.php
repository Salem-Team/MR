<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve current tenant from subdomain or authenticated user.
 * Sets request attribute and ensures user can only access their tenant.
 */
class InitializeTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $tenant = $this->resolveTenant($request);
        } catch (\Illuminate\Database\QueryException|\PDOException $e) {
            // بدون tenant: يُسمح للطلب بالوصول لمعالج الأخطاء/صفحات الضيف بدل سقوط الـ pipeline
            try {
                \Illuminate\Support\Facades\Log::channel('single')->debug('InitializeTenant: skipped (database unavailable)', [
                    'message' => $e->getMessage(),
                    'path' => $request->path(),
                ]);
            } catch (\Throwable) {
            }
            $tenant = null;
        }

        if ($tenant) {
            $request->attributes->set('tenant', $tenant);
            $request->attributes->set('tenant_id', $tenant->id);

            if (auth()->check()) {
                $user = auth()->user();
                if (isset($user->tenant_id) && (int) $user->tenant_id !== (int) $tenant->id) {
                    abort(403, 'You do not have access to this tenant.');
                }
            }
        }

        return $next($request);
    }

    private function resolveTenant(Request $request): ?Tenant
    {
        $host = $request->getHost();

        if (config('app.env') === 'local' || ! config('tenant.subdomain_required', false)) {
            if (auth()->check() && isset(auth()->user()->tenant_id)) {
                return Tenant::find(auth()->user()->tenant_id);
            }

            return Tenant::where('slug', 'default')->first() ?? Tenant::first();
        }

        $parts = explode('.', $host);
        if (count($parts) >= 2) {
            $subdomain = $parts[0];
            if (! in_array($subdomain, ['www', 'api', 'app'], true)) {
                $tenant = Tenant::where('slug', $subdomain)->where('status', 'active')->first();
                if ($tenant) {
                    return $tenant;
                }
            }
        }

        if (auth()->check() && isset(auth()->user()->tenant_id)) {
            return Tenant::find(auth()->user()->tenant_id);
        }

        return null;
    }
}
