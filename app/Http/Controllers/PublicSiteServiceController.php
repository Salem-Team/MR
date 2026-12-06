<?php

namespace App\Http\Controllers;

use App\Models\ResourceArticle;
use App\Models\SiteService;
use App\Services\Seo\SeoService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PublicSiteServiceController extends Controller
{
    public function __construct(
        private readonly SeoService $seo,
    ) {}
    /**
     * Public index: all active services (SEO hub).
     */
    public function index(): SymfonyResponse
    {
        $services = collect();
        if (Schema::hasTable('site_services')) {
            $services = SiteService::active()
                ->ordered()
                ->get(['id', 'title', 'slug', 'description', 'icon', 'category', 'sort_order']);

            // Self-heal: صفوف قديمة بلا slug كانت تُستبعد من الصفحة العامة بينما تظهر في اللاندينغ
            foreach ($services as $service) {
                if (trim((string) $service->slug) !== '') {
                    continue;
                }
                $service->slug = SiteService::ensureUniqueSlug(null, $service->title, $service->id);
                $service->save();
            }
        }

        $baseTitle = 'الخدمات | '.branding()->displayName();
        $baseDesc = branding()->websiteDescription()
            ?: 'اكتشف خدمات '.branding()->displayName().' وحلول إدارة الأعمال.';

        return Inertia::render('Public/SiteServicesIndex', [
            'services' => $services,
            'seo' => [
                'title' => $baseTitle,
                'description' => Str::limit($baseDesc, 160, ''),
                'keywords' => $this->seo->defaultKeywords(),
                'canonicalPath' => '/services',
            ],
            'jsonLdGraph' => [
                '@context' => 'https://schema.org',
                '@graph' => array_values(array_filter([
                    $this->seo->organizationAccountingNode(),
                    $this->seo->breadcrumbNode([
                        ['name' => 'الرئيسية', 'path' => '/'],
                        ['name' => 'الخدمات', 'path' => '/services'],
                    ]),
                ])),
            ],
        ])->toResponse(request())->header(
            'Cache-Control',
            config('app.debug')
                ? 'no-store, no-cache, must-revalidate, max-age=0'
                : 'public, max-age=120, stale-while-revalidate=300'
        );
    }

    /**
     * Public service detail page (programmatic SEO).
     */
    public function show(string $slug): SymfonyResponse
    {
        $service = SiteService::active()
            ->where('slug', $slug)
            ->firstOrFail();

        $plainDesc = trim(preg_replace('/\s+/', ' ', strip_tags((string) $service->description)));
        $metaTitle = $service->meta_title ?: ($service->title.' | '.branding()->displayName());
        $metaDesc = $service->meta_description ?: Str::limit($plainDesc, 158, '');

        $organizationSchema = $this->seo->organizationAccountingNode();
        $serviceSchema = $this->serviceJsonLd($service, $metaDesc);
        $breadcrumbSchema = $this->seo->breadcrumbNode([
            ['name' => 'الرئيسية', 'path' => '/'],
            ['name' => 'الخدمات', 'path' => '/services'],
            ['name' => $service->title, 'path' => '/services/'.$service->slug],
        ]);

        $relatedArticles = collect();
        if (Schema::hasTable('resource_articles')) {
            $relatedArticles = ResourceArticle::query()
                ->published()
                ->where('primary_site_service_id', $service->id)
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->limit(8)
                ->get(['id', 'title', 'slug', 'published_at']);
        }

        return Inertia::render('Public/SiteServiceShow', [
            'service' => [
                'id' => $service->id,
                'title' => $service->title,
                'slug' => $service->slug,
                'description' => $service->description,
                'icon' => $service->icon,
                'category' => $service->category,
            ],
            'relatedArticles' => $relatedArticles,
            'seo' => [
                'title' => Str::limit($metaTitle, 255, ''),
                'description' => Str::limit($metaDesc, 160, ''),
                'keywords' => $this->seo->defaultKeywords().'، '.$service->title,
                'canonicalPath' => '/services/'.$service->slug,
            ],
            'jsonLdGraph' => [
                '@context' => 'https://schema.org',
                '@graph' => array_values(array_filter([
                    $organizationSchema,
                    $serviceSchema,
                    $breadcrumbSchema,
                ])),
            ],
        ])->toResponse(request())->header(
            'Cache-Control',
            config('app.debug')
                ? 'no-store, no-cache, must-revalidate, max-age=0'
                : 'public, max-age=120, stale-while-revalidate=300'
        );
    }

    private function serviceJsonLd(SiteService $service, string $description): array
    {
        $base = rtrim((string) config('app.url'), '/');
        $url = $base.'/services/'.$service->slug;
        $schemaTypes = config('seo.organization_schema_types', ['Organization']);
        if (is_string($schemaTypes)) {
            $schemaTypes = preg_split('/\s*,\s*/', $schemaTypes) ?: ['Organization'];
        }
        $schemaTypes = is_array($schemaTypes) ? array_values(array_filter($schemaTypes)) : ['Organization'];
        $providerType = (string) ($schemaTypes[0] ?? 'Organization');

        return [
            '@context' => 'https://schema.org',
            '@type' => 'Service',
            'name' => $service->title,
            'description' => $description,
            'url' => $url,
            'serviceType' => $service->category ?: (string) config('seo.default_service_type', 'ProfessionalService'),
            'provider' => [
                '@type' => $providerType,
                'name' => branding()->displayName(),
                'url' => $base !== '' ? $base.'/' : null,
            ],
            'areaServed' => [
                '@type' => 'Country',
                'name' => (string) config('seo.area_served_country', 'Egypt'),
            ],
        ];
    }

}
