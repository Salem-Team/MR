<?php

namespace App\Http\Controllers;

use App\Models\BlogSectionSetting;
use App\Models\ResourceArticle;
use App\Services\Seo\SeoService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PublicResourceArticleController extends Controller
{
    public function __construct(
        private readonly SeoService $seo,
    ) {}

    public function index(): SymfonyResponse
    {
        $articles = collect();
        $setting = BlogSectionSetting::instance();
        $request = request();
        $sort = (string) $request->input('sort', 'newest');
        $priceStats = ['min' => 0, 'max' => 0, 'count' => 0];

        if (Schema::hasTable('resource_articles')) {
            // Compute price range from paid published articles
            $statsRow = ResourceArticle::query()
                ->published()
                ->where('is_free', false)
                ->whereNotNull('price')
                ->selectRaw('MIN(price) as min_price, MAX(price) as max_price, COUNT(*) as cnt')
                ->first();

            if ($statsRow && $statsRow->cnt > 0) {
                $priceStats = [
                    'min' => (int) floor((float) $statsRow->min_price),
                    'max' => (int) ceil((float) $statsRow->max_price),
                    'count' => (int) $statsRow->cnt,
                ];
            }

            $query = ResourceArticle::query()->published();

            // Filters
            if ($request->filled('category')) {
                $query->where('category', $request->string('category'));
            }

            $priceFilter = $request->string('price')->toString();
            if ($priceFilter === 'free') {
                $query->where('is_free', true);
            } elseif ($priceFilter === 'paid') {
                $query->where('is_free', false);
                if ($request->filled('price_min')) {
                    $query->where('price', '>=', (float) $request->input('price_min'));
                }
                if ($request->filled('price_max')) {
                    $query->where('price', '<=', (float) $request->input('price_max'));
                }
            }

            if ($request->filled('q')) {
                $term = '%'.$request->string('q').'%';
                $query->where(function ($q) use ($term) {
                    $q->where('title', 'like', $term)
                        ->orWhere('meta_description', 'like', $term);
                });
            }
            if ($request->filled('tag')) {
                $term = '%'.$request->string('tag').'%';
                $query->where('tags', 'like', $term);
            }

            match ($sort) {
                'oldest' => $query->orderBy('published_at')->orderBy('id'),
                'title_asc' => $query->orderBy('title')->orderByDesc('published_at')->orderByDesc('id'),
                'price_asc' => $query->orderByRaw('CASE WHEN is_free = 1 THEN 0 ELSE 1 END')->orderBy('price')->orderByDesc('published_at'),
                'price_desc' => $query->orderByRaw('CASE WHEN is_free = 1 THEN 0 ELSE 1 END')->orderByDesc('price')->orderByDesc('published_at'),
                default => $query->orderByDesc('published_at')->orderByDesc('id'),
            };

            $articles = $query
                ->get(['id', 'title', 'slug', 'meta_description', 'published_at', 'cover_image',
                    'category', 'tags', 'is_free', 'price', 'price_currency', 'price_label'])
                ->map(fn ($a) => array_merge($a->toArray(), [
                    'cover_image_url' => $a->cover_image_url,
                    'formatted_price' => $a->formatted_price,
                ]));
        }

        // All available categories from published articles
        $allCategories = Schema::hasTable('resource_articles')
            ? ResourceArticle::query()->published()->whereNotNull('category')->distinct()->pluck('category')->sort()->values()
            : collect();
        $allTags = collect();
        if (Schema::hasTable('resource_articles')) {
            $allTags = ResourceArticle::query()
                ->published()
                ->whereNotNull('tags')
                ->pluck('tags')
                ->flatMap(function ($tags) {
                    return collect(explode(',', (string) $tags))
                        ->map(fn ($tag) => trim($tag))
                        ->filter();
                })
                ->unique()
                ->sort()
                ->values();
        }

        $sectionLabel = $setting->section_label ?: 'المقالات';
        $title = $sectionLabel.' | '.branding()->displayName();
        $desc = 'مقالات وإرشادات عملية للشركات والفرق المهنية.';

        $totalStats = ['total' => 0, 'free' => 0, 'paid' => 0];
        if (Schema::hasTable('resource_articles')) {
            $row = ResourceArticle::query()
                ->published()
                ->selectRaw('COUNT(*) as total, SUM(CASE WHEN is_free = 1 THEN 1 ELSE 0 END) as free_count, SUM(CASE WHEN is_free = 0 THEN 1 ELSE 0 END) as paid_count')
                ->first();
            if ($row) {
                $totalStats = [
                    'total' => (int) $row->total,
                    'free' => (int) $row->free_count,
                    'paid' => (int) $row->paid_count,
                ];
            }
        }

        return Inertia::render('Public/ResourceArticlesIndex', [
            'articles' => $articles,
            'allCategories' => $allCategories,
            'allTags' => $allTags,
            'priceStats' => $priceStats,
            'totalStats' => $totalStats,
            'activeFilters' => [
                'category' => $request->input('category', ''),
                'price' => $request->input('price', ''),
                'price_min' => $request->input('price_min', ''),
                'price_max' => $request->input('price_max', ''),
                'q' => $request->input('q', ''),
                'tag' => $request->input('tag', ''),
                'sort' => $sort,
            ],
            'setting' => [
                'is_visible' => $setting->is_visible,
                'section_label' => $setting->section_label,
                'section_description' => $setting->section_description,
            ],
            'seo' => [
                'title' => $title,
                'description' => Str::limit($desc, 160, ''),
                'keywords' => $this->seo->defaultKeywords().'، مقالات، إرشادات',
                'canonicalPath' => '/resources',
            ],
        ])->toResponse(request())->header(
            'Cache-Control',
            config('app.debug')
                ? 'no-store, no-cache, must-revalidate, max-age=0'
                : 'public, max-age=60, stale-while-revalidate=120'
        );
    }

    public function show(string $slug): SymfonyResponse
    {
        $article = ResourceArticle::query()
            ->published()
            ->where('slug', $slug)
            ->with(['primarySiteService:id,title,slug'])
            ->firstOrFail();

        // Increment views asynchronously-safe (atomic)
        $article->incrementViews();

        $plain = trim(preg_replace('/\s+/', ' ', strip_tags(Str::limit($article->content, 400, ''))));
        $metaTitle = $article->meta_title ?: ($article->title.' | '.branding()->displayName());
        $metaDesc = $article->meta_description ?: Str::limit($plain, 158, '');

        $sectionListName = BlogSectionSetting::instance()->section_label ?: 'المقالات';

        $graph = array_values(array_filter([
            $this->seo->organizationAccountingNode(),
            $this->articleJsonLd($article, $metaDesc, $metaTitle),
            $this->seo->breadcrumbNode([
                ['name' => 'الرئيسية', 'path' => '/'],
                ['name' => $sectionListName, 'path' => '/resources'],
                ['name' => $article->title, 'path' => '/resources/'.$article->slug],
            ]),
            $this->faqJsonLd($article),
        ]));

        return Inertia::render('Public/ResourceArticleShow', [
            'article' => [
                'id' => $article->id,
                'title' => $article->title,
                'slug' => $article->slug,
                'content' => $article->content,
                'keywords' => $article->keywords,
                'published_at' => $article->published_at?->toIso8601String(),
                'cover_image_url' => $article->cover_image_url,
                'show_cta_button' => $article->show_cta_button,
                'cta_button_text' => $article->cta_button_text ?: 'سجل معانا',
                'category' => $article->category,
                'is_free' => $article->is_free,
                'price' => $article->price,
                'price_currency' => $article->price_currency,
                'price_label' => $article->price_label,
                'formatted_price' => $article->formatted_price,
                'primary_site_service' => $article->primarySiteService ? [
                    'id' => $article->primarySiteService->id,
                    'title' => $article->primarySiteService->title,
                    'slug' => $article->primarySiteService->slug,
                ] : null,
                'faq_json' => $article->faq_json,
            ],
            'seo' => [
                'title' => Str::limit($metaTitle, 255, ''),
                'description' => Str::limit($metaDesc, 160, ''),
                'keywords' => $article->keywords ?: $this->seo->defaultKeywords(),
                'canonicalPath' => '/resources/'.$article->slug,
                'coverImageUrl' => $article->cover_image_url,
            ],
            'jsonLdGraph' => [
                '@context' => 'https://schema.org',
                '@graph' => $graph,
            ],
        ])->toResponse(request())->header(
            'Cache-Control',
            config('app.debug')
                ? 'no-store, no-cache, must-revalidate, max-age=0'
                : 'public, max-age=120, stale-while-revalidate=300'
        );
    }

    private function articleJsonLd(ResourceArticle $article, string $description, string $headline): array
    {
        $base = rtrim((string) config('app.url'), '/');
        $url = $base.'/resources/'.$article->slug;

        $data = [
            '@type' => 'Article',
            'headline' => $headline,
            'name' => $article->title,
            'description' => $description,
            'inLanguage' => 'ar-EG',
            'mainEntityOfPage' => $url,
            'url' => $url,
            'datePublished' => $article->published_at?->toIso8601String(),
            'dateModified' => $article->updated_at->toIso8601String(),
            'author' => [
                '@type' => 'Organization',
                'name' => branding()->displayName(),
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => branding()->displayName(),
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => branding()->logoLightAbsoluteUrl(),
                ],
            ],
        ];

        if ($article->cover_image_url) {
            $data['image'] = $article->cover_image_url;
        }

        if ($article->keywords) {
            $data['keywords'] = $article->keywords;
        }

        return $data;
    }

    private function faqJsonLd(ResourceArticle $article): ?array
    {
        $faqs = $article->faq_json;
        if (! is_array($faqs) || $faqs === []) {
            return null;
        }

        $main = [];
        foreach ($faqs as $row) {
            if (empty($row['question']) || empty($row['answer'])) {
                continue;
            }
            $main[] = [
                '@type' => 'Question',
                'name' => $row['question'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $row['answer'],
                ],
            ];
        }

        if ($main === []) {
            return null;
        }

        return [
            '@type' => 'FAQPage',
            'mainEntity' => $main,
        ];
    }
}
