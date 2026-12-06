<?php

namespace App\Http\Controllers;

use App\Http\Traits\AuthorizesCrud;
use App\Models\ResourceArticle;
use App\Models\SiteService;
use App\Support\ArticleHtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class SiteResourceArticleController extends Controller
{
    use AuthorizesCrud;

    public function index(Request $request): Response
    {
        $this->authorize('site.resource_articles.view');

        $items = ResourceArticle::query()
            ->with('primarySiteService:id,title')
            ->withCount('leads')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();

        $can = $this->crudCan($request, [
            'create' => 'site.resource_articles.create',
            'edit'   => 'site.resource_articles.edit',
            'delete' => 'site.resource_articles.delete',
        ]);

        $stats = [
            'total'     => $items->count(),
            'published' => $items->where('status', 'published')->count(),
            'draft'     => $items->where('status', 'draft')->count(),
            'archived'  => $items->where('status', 'archived')->count(),
            'views'     => $items->sum('views_count'),
        ];

        return Inertia::render('SiteResourceArticles/Index', [
            'items' => $items->map(fn ($a) => array_merge($a->toArray(), [
                'cover_image_url' => $a->cover_image_url,
                'leads_count'     => $a->leads_count,
            ])),
            'can'   => $can,
            'stats' => $stats,
        ]);
    }

    public function create(): Response
    {
        $this->authorize('site.resource_articles.create');

        $services = SiteService::query()
            ->active()
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->ordered()
            ->get(['id', 'title', 'slug']);

        return Inertia::render('SiteResourceArticles/Create', [
            'services'   => $services,
            'categories' => array_keys(ResourceArticle::categories()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('site.resource_articles.create');

        $validated = $request->validate([
            'title'                    => ['required', 'string', 'max:255'],
            'slug'                     => ['nullable', 'string', 'max:160', 'regex:/^$|^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'content'                  => ['required', 'string', 'max:500000'],
            'cover_image'              => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'category'                 => ['nullable', 'string', 'max:80'],
            'tags'                     => ['nullable', 'string', 'max:400'],
            'is_free'                  => ['nullable', 'boolean'],
            'price'                    => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'price_currency'           => ['nullable', 'string', 'max:10'],
            'price_label'              => ['nullable', 'string', 'max:120'],
            'meta_title'               => ['nullable', 'string', 'max:255'],
            'meta_description'         => ['nullable', 'string', 'max:320'],
            'keywords'                 => ['nullable', 'string', 'max:500'],
            'status'                   => ['required', 'in:draft,published,archived'],
            'published_at'             => ['nullable', 'date'],
            'primary_site_service_id'  => ['nullable', 'integer', 'exists:site_services,id'],
            'faq_json'                 => ['nullable', 'array'],
            'faq_json.*.question'      => ['required_with:faq_json', 'string', 'max:500'],
            'faq_json.*.answer'        => ['required_with:faq_json', 'string', 'max:2000'],
            'show_cta_button'          => ['nullable', 'boolean'],
            'cta_button_text'          => ['nullable', 'string', 'max:120'],
        ], [
            'title.required'  => 'عنوان المقال مطلوب.',
            'slug.regex'      => 'يجب أن يكون الرابط بالإنجليزية (مثل vat-guide-egypt).',
            'cover_image.max' => 'حجم الصورة يجب ألا يتجاوز 4 ميجابايت.',
            'price.numeric'   => 'السعر يجب أن يكون رقماً.',
        ]);

        $validated['content']          = ArticleHtmlSanitizer::sanitize($validated['content']);
        $validated['is_free']          = filter_var($validated['is_free'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $validated['show_cta_button']  = filter_var($validated['show_cta_button'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (($validated['slug'] ?? '') === '') {
            $validated['slug'] = null;
        }
        if (empty($validated['cta_button_text'])) {
            $validated['cta_button_text'] = 'سجل معانا';
        }
        if ($validated['is_free']) {
            $validated['price'] = null;
        }
        if (empty($validated['price_currency'])) {
            $validated['price_currency'] = 'EGP';
        }

        $validated['faq_json'] = $this->normalizeFaqJson($validated['faq_json'] ?? null);

        if (! empty($validated['published_at'])) {
            $validated['published_at'] = \Carbon\Carbon::parse($validated['published_at']);
        }
        if ($validated['status'] !== 'published') {
            $validated['published_at'] = null;
        } elseif (empty($validated['published_at'])) {
            $validated['published_at'] = now();
        }

        if ($request->hasFile('cover_image')) {
            $validated['cover_image'] = $request->file('cover_image')
                ->store('articles/covers', 'public');
        } else {
            unset($validated['cover_image']);
        }

        ResourceArticle::create($validated);

        return redirect()
            ->route('site.resource-articles.index')
            ->with('success', 'تم إنشاء المقال.');
    }

    public function edit(ResourceArticle $article): Response
    {
        $this->authorize('site.resource_articles.edit');

        $services = SiteService::query()
            ->active()
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->ordered()
            ->get(['id', 'title', 'slug']);

        $item = $article->load('primarySiteService:id,title,slug');

        return Inertia::render('SiteResourceArticles/Edit', [
            'item'       => array_merge($item->toArray(), [
                'cover_image_url' => $item->cover_image_url,
            ]),
            'services'   => $services,
            'categories' => array_keys(ResourceArticle::categories()),
        ]);
    }

    public function update(Request $request, ResourceArticle $article): RedirectResponse
    {
        $this->authorize('site.resource_articles.edit');

        $validated = $request->validate([
            'title'                    => ['required', 'string', 'max:255'],
            'slug'                     => ['nullable', 'string', 'max:160', 'regex:/^$|^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'content'                  => ['required', 'string', 'max:500000'],
            'cover_image'              => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'remove_cover_image'       => ['nullable', 'boolean'],
            'category'                 => ['nullable', 'string', 'max:80'],
            'tags'                     => ['nullable', 'string', 'max:400'],
            'is_free'                  => ['nullable', 'boolean'],
            'price'                    => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'price_currency'           => ['nullable', 'string', 'max:10'],
            'price_label'              => ['nullable', 'string', 'max:120'],
            'meta_title'               => ['nullable', 'string', 'max:255'],
            'meta_description'         => ['nullable', 'string', 'max:320'],
            'keywords'                 => ['nullable', 'string', 'max:500'],
            'status'                   => ['required', 'in:draft,published,archived'],
            'published_at'             => ['nullable', 'date'],
            'primary_site_service_id'  => ['nullable', 'integer', 'exists:site_services,id'],
            'faq_json'                 => ['nullable', 'array'],
            'faq_json.*.question'      => ['required_with:faq_json', 'string', 'max:500'],
            'faq_json.*.answer'        => ['required_with:faq_json', 'string', 'max:2000'],
            'show_cta_button'          => ['nullable', 'boolean'],
            'cta_button_text'          => ['nullable', 'string', 'max:120'],
        ], [
            'slug.regex'      => 'يجب أن يكون الرابط بالإنجليزية (مثل vat-guide-egypt).',
            'cover_image.max' => 'حجم الصورة يجب ألا يتجاوز 4 ميجابايت.',
        ]);

        $validated['content']         = ArticleHtmlSanitizer::sanitize($validated['content']);
        $validated['is_free']         = filter_var($validated['is_free'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $validated['show_cta_button'] = filter_var($validated['show_cta_button'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (($validated['slug'] ?? '') === '') {
            $validated['slug'] = null;
        }
        if (empty($validated['cta_button_text'])) {
            $validated['cta_button_text'] = 'سجل معانا';
        }
        if ($validated['is_free']) {
            $validated['price'] = null;
        }
        if (empty($validated['price_currency'])) {
            $validated['price_currency'] = 'EGP';
        }

        $validated['faq_json'] = $this->normalizeFaqJson($validated['faq_json'] ?? null);

        if (! empty($validated['published_at'])) {
            $validated['published_at'] = \Carbon\Carbon::parse($validated['published_at']);
        }
        if ($validated['status'] !== 'published') {
            $validated['published_at'] = null;
        } elseif (empty($validated['published_at'])) {
            $validated['published_at'] = $article->published_at ?? now();
        }

        if ($request->boolean('remove_cover_image') && $article->cover_image) {
            Storage::disk('public')->delete($article->cover_image);
            $validated['cover_image'] = null;
        }

        if ($request->hasFile('cover_image')) {
            if ($article->cover_image) {
                Storage::disk('public')->delete($article->cover_image);
            }
            $validated['cover_image'] = $request->file('cover_image')
                ->store('articles/covers', 'public');
        } else {
            unset($validated['cover_image']);
        }

        unset($validated['remove_cover_image']);

        $article->update($validated);

        return redirect()
            ->route('site.resource-articles.index')
            ->with('success', 'تم تحديث المقال.');
    }

    public function destroy(ResourceArticle $article): RedirectResponse
    {
        $this->authorize('site.resource_articles.delete');

        if ($article->cover_image) {
            Storage::disk('public')->delete($article->cover_image);
        }

        $article->delete();

        return redirect()
            ->route('site.resource-articles.index')
            ->with('success', 'تم حذف المقال.');
    }

    /** @param array<int, array{question?: string, answer?: string}>|null $faq */
    private function normalizeFaqJson(?array $faq): ?array
    {
        if ($faq === null || $faq === []) {
            return null;
        }
        $out = array_values(array_filter(
            $faq,
            fn ($row) => ! empty(trim((string) ($row['question'] ?? '')))
                && ! empty(trim((string) ($row['answer'] ?? '')))
        ));

        return $out === [] ? null : $out;
    }
}
