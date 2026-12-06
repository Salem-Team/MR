<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;

/**
 * يتحقق أن كل URI من إعداد السايدبار يطابق مساراً مسجلاً (مناسب بعد route:cache في الإنتاج).
 */
final class SidebarNavRouteVerifier
{
    /**
     * @return list<string> رسائل خطأ؛ فارغ إذا نجح الكل
     */
    public static function unresolvedUris(Router $router): array
    {
        /** @var list<string> $uris */
        $uris = config('sidebar_nav_paths.get_uris', []);

        $failures = [];

        foreach ($uris as $uri) {
            $parsed = parse_url($uri);
            $path = $parsed['path'] ?? '/';
            if ($path === '') {
                $path = '/';
            }
            $query = [];
            if (! empty($parsed['query'])) {
                parse_str($parsed['query'], $query);
            }

            try {
                $request = Request::create($path, 'GET', $query, [], [], [
                    'REQUEST_URI' => $uri,
                    'HTTP_ACCEPT' => 'text/html',
                ]);
                $router->getRoutes()->match($request);
            } catch (\Throwable $e) {
                $failures[] = sprintf('%s → %s', $uri, $e->getMessage());
            }
        }

        return $failures;
    }
}
