<?php

declare(strict_types=1);

namespace App\Http\Middleware\Platform;

use App\Support\Http\StandaloneErrorPage;
use App\Support\Platform\PlatformSettings;
use App\Support\Platform\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Answers for hosts that have no open company behind them, and serves the uploads of the ones that do. */
class GuardTenantHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Tenancy::hostType() === Tenancy::HOST_UNKNOWN) {
            return $this->page($request, 404, 'الموقع غير موجود', ['لا توجد شركة مسجلة على هذا العنوان.']);
        }

        // The panel lists every tenant's logo and a closed company's page shows its own; nginx sends /storage of these hosts here.
        if (Tenancy::hostType() !== Tenancy::HOST_DEFAULT && $request->isMethodSafe() && $request->is('storage/tenant-brands/*')) {
            return $this->upload($request);
        }

        $tenant = Tenancy::hostType() === Tenancy::HOST_TENANT ? Tenancy::current() : null;
        if ($tenant === null) {
            return $next($request);
        }

        if (! Tenancy::isOpen($tenant)) {
            if ($request->header('X-Inertia')) { // someone was working when it closed: a full page load, not a small error window over their screen
                return response('', 409, ['X-Inertia-Location' => $tenant->url()]);
            }
            $settings = app(PlatformSettings::class);
            $contact = $settings->contactLine() ?? 'تواصل مع روتك سيستمز.';

            return match (true) {
                in_array($tenant->status, ['provisioning', 'failed'], true) => $this->page($request, 503, 'جارٍ تجهيز النظام', ['نظامك قيد التجهيز الآن. حدّث الصفحة بعد دقيقة.']),
                $tenant->status === 'active' => $this->page($request, 402, 'انتهى الاشتراك', [$settings->get('expired_message') ?? 'انتهت مدة اشتراك النظام. بياناتك محفوظة بالكامل وتعود فور التجديد.', $contact]),
                default => $this->page($request, 403, 'الحساب موقوف', [$settings->get('suspended_message') ?? 'تم إيقاف هذا الحساب مؤقتاً. بياناتك محفوظة.', $contact]),
            };
        }

        if ($request->isMethodSafe() && $request->is('storage/*')) {
            return $this->upload($request);
        }

        return $next($request);
    }

    /** Uploads live outside public/, in the tenant's own folder. Logos are written by the admin panel to the shared disk. */
    private function upload(Request $request): Response
    {
        $path = substr($request->decodedPath(), strlen('storage/'));
        abort_if(str_contains($path, '..'), 404);
        $file = str_starts_with($path, 'tenant-brands/')
            ? storage_path('app/public/'.$path)
            : Storage::disk('public')->path($path);
        abort_unless(is_file($file), 404);

        // Only the router prepares responses; without it the file goes out as text/html.
        return response()->file($file, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=3600'])->prepare($request);
    }

    /** @param  list<string>  $lines */
    private function page(Request $request, int $status, string $title, array $lines): Response
    {
        return $request->expectsJson() || $request->is('api/*')
            ? response()->json(['message' => $title], $status)
            : StandaloneErrorPage::fromParagraphs($status, $title, $title, $lines, 'info', actions: false);
    }
}
