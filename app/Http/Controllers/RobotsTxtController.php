<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class RobotsTxtController extends Controller
{
    /**
     * Generate robots.txt for SEO (allow public pages, disallow dashboard/API).
     */
    public function __invoke(): Response
    {
        $baseUrl = rtrim(config('app.url'), '/');
        $sitemapUrl = $baseUrl.'/sitemap.xml';

        $lines = [
            'User-agent: *',
            'Allow: /',
            'Allow: /locations',
            'Allow: /services',
            'Allow: /resources',
            'Disallow: /login',
            'Disallow: /forgot-password',
            'Disallow: /dashboard',
            'Disallow: /api',
            'Disallow: /admin',
            'Disallow: /user',
            'Disallow: /hr',
            'Disallow: /finance',
            'Disallow: /work',
            'Disallow: /projects',
            'Disallow: /clients',
            'Disallow: /roles',
            'Disallow: /permissions',
            'Disallow: /notifications',
            'Disallow: /calendar',
            'Disallow: /reports',
            'Disallow: /tickets',
            'Disallow: /qr',
            'Disallow: /inventory',
            'Disallow: /kpis',
            'Disallow: /branches',
            'Disallow: /custodies',
            'Disallow: /transport',
            'Disallow: /observability',
            'Disallow: /autonomous-system',
            'Disallow: /ai-erp-brain',
            'Disallow: /account',
            'Disallow: /errors',
            'Disallow: /unauthorized',
            'Disallow: /landing',
            'Disallow: /site',
            '',
            'Sitemap: '.$sitemapUrl,
        ];

        $body = implode("\n", $lines);

        return response($body, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
