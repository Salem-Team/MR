<?php

namespace App\Http\Controllers;

use App\Models\ResourceArticle;
use App\Models\SiteService;
use App\Services\Seo\SeoService;
use Carbon\Carbon;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;

class SitemapController extends Controller
{
    public function __construct(
        private readonly SeoService $seo,
    ) {}

    /**
     * Generate sitemap.xml for public pages (SEO).
     */
    public function __invoke(): Response
    {
        $urls = config('seo.sitemap_urls', []);
        $baseUrl = rtrim(config('app.url'), '/');

        foreach ($this->seo->branches() as $branch) {
            $slug = (string) ($branch['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            $path = '/locations/'.$slug;
            if (! isset($urls[$path])) {
                $urls[$path] = ['changefreq' => 'monthly', 'priority' => '0.9'];
            }
        }

        if (Schema::hasTable('site_services')) {
            $services = SiteService::query()
                ->active()
                ->whereNotNull('slug')
                ->where('slug', '!=', '')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['slug', 'updated_at']);

            foreach ($services as $service) {
                $path = '/services/'.$service->slug;
                if (! isset($urls[$path])) {
                    $urls[$path] = [
                        'changefreq' => 'monthly',
                        'priority' => '0.75',
                        'lastmod' => $service->updated_at,
                    ];
                }

                foreach ($this->seo->branches() as $branch) {
                    $branchSlug = (string) ($branch['slug'] ?? '');
                    if ($branchSlug === '') {
                        continue;
                    }
                    $locServicePath = '/locations/'.$branchSlug.'/'.$service->slug;
                    if (! isset($urls[$locServicePath])) {
                        $urls[$locServicePath] = [
                            'changefreq' => 'monthly',
                            'priority' => '0.7',
                            'lastmod' => $service->updated_at,
                        ];
                    }
                }
            }
        }

        if (Schema::hasTable('resource_articles')) {
            $articles = ResourceArticle::query()
                ->published()
                ->orderByDesc('published_at')
                ->get(['slug', 'updated_at', 'published_at']);

            foreach ($articles as $article) {
                $path = '/resources/'.$article->slug;
                if (! isset($urls[$path])) {
                    $urls[$path] = [
                        'changefreq' => 'weekly',
                        'priority' => '0.7',
                        'lastmod' => $article->updated_at ?? $article->published_at,
                    ];
                }
            }
        }

        $xml = $this->buildSitemapXml($baseUrl, $urls);

        return response($xml, 200, [
            'Content-Type' => 'application/xml',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function buildSitemapXml(string $baseUrl, array $urls): string
    {
        $defaultLastmod = now()->toAtomString();

        $entries = '';
        foreach ($urls as $path => $options) {
            $changefreq = $options['changefreq'] ?? 'weekly';
            $priority = $options['priority'] ?? '0.8';
            $lastmod = $defaultLastmod;
            if (! empty($options['lastmod'])) {
                $lastmod = $options['lastmod'] instanceof Carbon
                    ? $options['lastmod']->toAtomString()
                    : Carbon::parse($options['lastmod'])->toAtomString();
            }
            $loc = $baseUrl.$path;
            $entries .= "  <url>\n";
            $entries .= '    <loc>'.e($loc)."</loc>\n";
            $entries .= "    <lastmod>{$lastmod}</lastmod>\n";
            $entries .= "    <changefreq>{$changefreq}</changefreq>\n";
            $entries .= "    <priority>{$priority}</priority>\n";
            $entries .= "  </url>\n";
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n".
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n".
            $entries.
            '</urlset>';
    }
}
