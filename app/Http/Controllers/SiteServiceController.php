<?php

namespace App\Http\Controllers;

use App\Http\Traits\AuthorizesCrud;
use App\Models\SiteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SiteServiceController extends Controller
{
    use AuthorizesCrud;

    public function index(Request $request): Response
    {
        $this->authorize('site.services.view');

        $items = SiteService::ordered()->get();

        $can = $this->crudCan($request, [
            'create' => 'site.services.create',
            'edit' => 'site.services.edit',
            'delete' => 'site.services.delete',
        ]);

        $stats = [
            'total'    => $items->count(),
            'active'   => $items->where('is_active', true)->count(),
            'inactive' => $items->where('is_active', false)->count(),
            'with_icon' => $items->filter(fn ($s) => !empty($s->icon))->count(),
        ];

        return Inertia::render('SiteServices/Index', [
            'items' => $items,
            'can'   => $can,
            'stats' => $stats,
        ]);
    }

    public function create(): Response
    {
        $this->authorize('site.services.create');

        return Inertia::render('SiteServices/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('site.services.create');

        $validated = $request->validateForm([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:120', 'regex:/^$|^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['nullable', 'string', 'max:2000'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'icon' => ['nullable', 'string', 'max:80'],
            'category' => ['nullable', 'string', 'max:60'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'title.required' => 'عنوان الخدمة مطلوب.',
            'slug.regex' => 'يجب أن يكون Slug بالإنجليزية وأرقام وشرطات فقط (مثل tax-returns).',
        ]);

        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['icon'] = trim((string) ($validated['icon'] ?? '')) ?: 'tabler-briefcase';
        $validated['slug'] = SiteService::ensureUniqueSlug(
            ($validated['slug'] ?? '') !== '' ? $validated['slug'] : null,
            $validated['title'],
            null,
        );

        SiteService::create($validated);

        return redirect()
            ->route('site.services.index')
            ->with('success', 'تمت إضافة الخدمة بنجاح.');
    }

    public function edit(SiteService $service): Response
    {
        $this->authorize('site.services.edit');

        return Inertia::render('SiteServices/Edit', [
            'item' => $service,
        ]);
    }

    public function update(Request $request, SiteService $service): RedirectResponse
    {
        $this->authorize('site.services.edit');

        $validated = $request->validateForm([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:120', 'regex:/^$|^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['nullable', 'string', 'max:2000'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'icon' => ['nullable', 'string', 'max:80'],
            'category' => ['nullable', 'string', 'max:60'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'slug.regex' => 'يجب أن يكون Slug بالإنجليزية وأرقام وشرطات فقط (مثل tax-returns).',
        ]);

        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['icon'] = trim((string) ($validated['icon'] ?? '')) ?: 'tabler-briefcase';
        $validated['slug'] = SiteService::ensureUniqueSlug(
            ($validated['slug'] ?? '') !== '' ? $validated['slug'] : null,
            $validated['title'],
            $service->id,
        );

        $service->update($validated);

        return redirect()
            ->route('site.services.index')
            ->with('success', 'تم تحديث الخدمة بنجاح.');
    }

    public function destroy(SiteService $service): RedirectResponse
    {
        $this->authorize('site.services.delete');

        $service->delete();

        return redirect()
            ->route('site.services.index')
            ->with('success', 'تم حذف الخدمة بنجاح.');
    }
}
