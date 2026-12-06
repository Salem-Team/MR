<?php

namespace App\Http\Controllers;

use App\Models\SiteService;
use App\Services\Seo\SeoService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PublicLocationController extends Controller
{
    public function __construct(
        private readonly SeoService $seo,
    ) {}

    public function index(): SymfonyResponse
    {
        $branches = $this->seo->branches();
        $services = $this->activeServicesSummary();

        return Inertia::render('Public/LocationsIndex', [
            'branches' => $branches,
            'services' => $services,
            'seo' => $this->seo->locationsIndexMeta(),
            'jsonLdGraph' => $this->seo->locationsIndexJsonLdGraph(),
        ])->toResponse(request())->header(
            'Cache-Control',
            $this->cacheControl()
        );
    }

    public function show(string $slug): SymfonyResponse
    {
        $branch = $this->seo->branchBySlug($slug);
        if ($branch === null) {
            abort(404);
        }

        $services = $this->activeServicesSummary();

        return Inertia::render('Public/LocationShow', [
            'branch' => $branch,
            'services' => $services,
            'seo' => $this->seo->locationMeta($branch),
            'jsonLdGraph' => $this->seo->locationJsonLdGraph($branch),
        ])->toResponse(request())->header(
            'Cache-Control',
            $this->cacheControl()
        );
    }

    public function showService(string $locationSlug, string $serviceSlug): SymfonyResponse
    {
        $branch = $this->seo->branchBySlug($locationSlug);
        if ($branch === null) {
            abort(404);
        }

        $service = SiteService::active()
            ->where('slug', $serviceSlug)
            ->firstOrFail();

        $plainDesc = trim(preg_replace('/\s+/', ' ', strip_tags((string) $service->description)));

        return Inertia::render('Public/LocationServiceShow', [
            'branch' => $branch,
            'service' => [
                'id' => $service->id,
                'title' => $service->title,
                'slug' => $service->slug,
                'description' => $service->description,
                'icon' => $service->icon,
                'category' => $service->category,
            ],
            'seo' => $this->seo->locationServiceMeta($branch, $service, $plainDesc),
            'jsonLdGraph' => $this->seo->locationServiceJsonLdGraph(
                $branch,
                $service,
                Str::limit($plainDesc, 300, '')
            ),
        ])->toResponse(request())->header(
            'Cache-Control',
            $this->cacheControl()
        );
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function activeServicesSummary()
    {
        if (! Schema::hasTable('site_services')) {
            return collect();
        }

        return SiteService::active()
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->ordered()
            ->get(['id', 'title', 'slug', 'description', 'icon', 'category'])
            ->map(fn (SiteService $s) => $this->utf8Row([
                'id' => $s->id,
                'title' => $s->title,
                'slug' => $s->slug,
                'description' => Str::limit(strip_tags((string) $s->description), 140, '…'),
                'icon' => $s->icon,
                'category' => $s->category,
            ]));
    }

    private function cacheControl(): string
    {
        return config('app.debug')
            ? 'no-store, no-cache, must-revalidate, max-age=0'
            : 'public, max-age=120, stale-while-revalidate=300';
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function utf8Row(array $row): array
    {
        foreach ($row as $key => $value) {
            if (is_string($value) && ! mb_check_encoding($value, 'UTF-8')) {
                $row[$key] = (string) @iconv('UTF-8', 'UTF-8//IGNORE', $value);
            }
        }

        return $row;
    }
}
