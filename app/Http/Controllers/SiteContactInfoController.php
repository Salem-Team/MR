<?php

namespace App\Http\Controllers;

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Requests\Site\StoreSiteContactInfoRequest;
use App\Http\Requests\Site\UpdateSiteContactInfoRequest;
use App\Http\Traits\AuthorizesCrud;
use App\Models\SiteContactInfo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SiteContactInfoController extends Controller
{
    use AuthorizesCrud;

    public function index(Request $request): Response
    {
        $this->authorize('site.contact_infos.view');

        $items = SiteContactInfo::ordered()->get();

        $can = $this->crudCan($request, [
            'create' => 'site.contact_infos.create',
            'edit' => 'site.contact_infos.edit',
            'delete' => 'site.contact_infos.delete',
        ]);

        return Inertia::render('SiteContactInfos/Index', [
            'items' => $items,
            'types' => SiteContactInfo::types(),
            'can' => $can,
        ]);
    }

    public function create(): Response
    {
        $this->authorize('site.contact_infos.create');

        return Inertia::render('SiteContactInfos/Create', [
            'types' => SiteContactInfo::types(),
        ]);
    }

    public function store(StoreSiteContactInfoRequest $request): RedirectResponse
    {
        $this->authorize('site.contact_infos.create');

        $validated = $request->validated();

        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['is_active'] = $request->boolean('is_active', true);

        if (($validated['type'] ?? '') !== SiteContactInfo::TYPE_BRANCH) {
            $validated['slug'] = null;
            $validated['locality'] = null;
            $validated['governorate'] = null;
            $validated['telephone'] = null;
        } else {
            $validated['slug'] = $this->resolveBranchSlug(
                $validated['slug'] ?? null,
                $validated['label'] ?? null,
                $validated['locality'] ?? null,
                $validated['governorate'] ?? null,
                null,
            );
        }

        SiteContactInfo::create($validated);
        HandleInertiaRequests::forgetFooterContactInfosCache();

        return redirect()
            ->route('site.contact-infos.index')
            ->with('success', 'تمت إضافة عنصر الاتصال بنجاح.');
    }

    public function edit(SiteContactInfo $site_contact_info): Response
    {
        $this->authorize('site.contact_infos.edit');

        return Inertia::render('SiteContactInfos/Edit', [
            'item' => $site_contact_info,
            'types' => SiteContactInfo::types(),
        ]);
    }

    public function update(UpdateSiteContactInfoRequest $request, SiteContactInfo $site_contact_info): RedirectResponse
    {
        $this->authorize('site.contact_infos.edit');

        $validated = $request->validated();

        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['is_active'] = $request->boolean('is_active', true);

        if (($validated['type'] ?? '') !== SiteContactInfo::TYPE_BRANCH) {
            $validated['slug'] = null;
            $validated['locality'] = null;
            $validated['governorate'] = null;
            $validated['telephone'] = null;
        } else {
            $validated['slug'] = $this->resolveBranchSlug(
                $validated['slug'] ?? null,
                $validated['label'] ?? null,
                $validated['locality'] ?? null,
                $validated['governorate'] ?? null,
                (int) $site_contact_info->id,
            );
        }

        $site_contact_info->update($validated);
        HandleInertiaRequests::forgetFooterContactInfosCache();

        return redirect()
            ->route('site.contact-infos.index')
            ->with('success', 'تم تحديث عنصر الاتصال بنجاح.');
    }

    public function destroy(SiteContactInfo $site_contact_info): RedirectResponse
    {
        $this->authorize('site.contact_infos.delete');

        $site_contact_info->delete();
        HandleInertiaRequests::forgetFooterContactInfosCache();

        return redirect()
            ->route('site.contact-infos.index')
            ->with('success', 'تم حذف عنصر الاتصال بنجاح.');
    }

    private function resolveBranchSlug(
        ?string $slug,
        ?string $label,
        ?string $locality,
        ?string $governorate,
        ?int $ignoreId,
    ): ?string {
        $slug = strtolower(trim((string) $slug));

        // Preserve existing public URL when admin leaves slug empty.
        if ($slug === '' && $ignoreId) {
            $existing = SiteContactInfo::query()->find($ignoreId);
            if ($existing && is_string($existing->slug) && trim($existing->slug) !== '') {
                return strtolower(trim($existing->slug));
            }

            $fromSeo = collect(app(\App\Services\Seo\SeoService::class)->branches())
                ->firstWhere('id', $ignoreId);
            if (is_array($fromSeo) && ! empty($fromSeo['slug'])) {
                return strtolower(trim((string) $fromSeo['slug']));
            }
        }

        if ($slug === '') {
            $seed = trim((string) ($locality ?: $label ?: 'branch'));
            $slug = \Illuminate\Support\Str::slug($seed, '-', 'en');
            if ($slug === '') {
                $slug = 'branch-'.substr(md5($seed.microtime()), 0, 8);
            }
            $gov = \Illuminate\Support\Str::slug(trim((string) $governorate), '-', 'en');
            if ($gov !== '') {
                $slug .= '-'.$gov;
            }
        }

        $base = $slug;
        $i = 2;
        while (
            SiteContactInfo::query()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }
}
