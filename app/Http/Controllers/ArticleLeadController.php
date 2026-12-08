<?php

namespace App\Http\Controllers;

use App\Models\ArticleLead;
use App\Models\ResourceArticle;
use App\Services\WebsiteLeadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ArticleLeadController extends Controller
{
    // ─── Public: store a new lead from a public article page ─────────────

    public function store(Request $request, string $slug): JsonResponse
    {
        $article = ResourceArticle::query()
            ->published()
            ->where('slug', $slug)
            ->where('show_cta_button', true)
            ->firstOrFail();

        $validated = $request->validate([
            'name'    => ['required', 'string', 'max:180'],
            'email'   => ['nullable', 'email', 'max:255'],
            'phone'   => ['required', 'string', 'min:7', 'max:30'],
            'message' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required'  => 'الاسم مطلوب.',
            'phone.required' => 'رقم الهاتف مطلوب.',
            'phone.min'      => 'رقم الهاتف يجب أن يكون على الأقل 7 أرقام.',
            'email.email'    => 'البريد الإلكتروني غير صالح.',
        ]);

        $validated['resource_article_id'] = $article->id;
        $validated['source_url'] = $request->header('Referer', request()->url());

        ArticleLead::create($validated);

        WebsiteLeadService::capture(
            $validated['name'],
            $validated['phone'],
            ($validated['message'] ?? null) ?: 'طلب من مقال: '.$article->title,
            $validated['email'] ?? null,
        );

        return response()->json(['success' => true, 'message' => 'تم تسجيل طلبك بنجاح! سنتواصل معك قريباً.']);
    }

    // ─── Admin: index ─────────────────────────────────────────────────────

    public function index(Request $request): Response
    {
        $this->authorize('site.article_leads.view');

        $query = ArticleLead::query()
            ->with('article:id,title,slug')
            ->latest();

        if ($request->filled('article_id')) {
            $query->where('resource_article_id', $request->integer('article_id'));
        }

        if ($request->filled('search')) {
            $term = '%' . $request->string('search') . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        $leads = $query->paginate(25)->withQueryString();

        $articles = ResourceArticle::query()
            ->select('id', 'title')
            ->orderByDesc('id')
            ->get();

        $stats = [
            'total'   => ArticleLead::count(),
            'today'   => ArticleLead::whereDate('created_at', today())->count(),
            'week'    => ArticleLead::where('created_at', '>=', now()->subDays(7))->count(),
        ];

        return Inertia::render('ArticleLeads/Index', [
            'leads'    => $leads,
            'articles' => $articles,
            'stats'    => $stats,
            'filters'  => $request->only(['search', 'article_id']),
        ]);
    }

    // ─── Admin: destroy ───────────────────────────────────────────────────

    public function destroy(ArticleLead $lead): RedirectResponse
    {
        $this->authorize('site.article_leads.delete');

        $lead->delete();

        return back()->with('success', 'تم حذف السجل.');
    }
}
