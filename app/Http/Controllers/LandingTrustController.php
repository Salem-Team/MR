<?php

namespace App\Http\Controllers;

use App\Models\LandingTrustedPartner;
use App\Models\LandingTrustSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class LandingTrustController extends Controller
{
    /**
     * When migrations for landing trust are not applied yet, avoid touching the DB
     * (otherwise QueryException becomes a generic "database unavailable" page).
     */
    private function trustTablesExist(): bool
    {
        return Schema::hasTable('landing_trust_settings')
            && Schema::hasTable('landing_trusted_partners');
    }

    private function redirectUnlessTrustTables(): ?RedirectResponse
    {
        if ($this->trustTablesExist()) {
            return null;
        }

        return redirect()
            ->route('landing.trust.index')
            ->with('error', 'جداول قسم «يثق بنا» غير مهيأة. نفّذ على السيرفر: php artisan migrate');
    }

    public function index(): Response
    {
        $this->authorize('landing.trusted.view');

        if (! $this->trustTablesExist()) {
            return Inertia::render('LandingTrust/Index', [
                'settings' => [
                    'heading' => 'يثق بنا شركات ومؤسسات رائدة',
                ],
                'partners' => [],
                'trustTablesReady' => false,
            ]);
        }

        $settings = LandingTrustSetting::current();
        $partners = LandingTrustedPartner::ordered()->get()->map(function (LandingTrustedPartner $partner): array {
            return [
                'id' => $partner->id,
                'name' => $partner->name,
                'show_name' => (bool) ($partner->show_name ?? true),
                'icon' => $partner->icon,
                'logo_url' => $partner->logo_url,
                'sort_order' => $partner->sort_order,
                'is_active' => $partner->is_active,
            ];
        })->values();

        return Inertia::render('LandingTrust/Index', [
            'settings' => [
                'heading' => $settings->heading,
            ],
            'partners' => $partners,
            'trustTablesReady' => true,
        ]);
    }

    public function updateHeading(Request $request): RedirectResponse
    {
        $this->authorize('landing.trusted.edit');

        if ($redirect = $this->redirectUnlessTrustTables()) {
            return $redirect;
        }

        $validated = $request->validateForm([
            'heading' => ['required', 'string', 'max:500'],
        ], [
            'heading.required' => 'نص العنوان مطلوب.',
        ]);

        $settings = LandingTrustSetting::current();
        $settings->update(['heading' => $validated['heading']]);

        return redirect()
            ->route('landing.trust.index')
            ->with('success', 'تم حفظ عنوان قسم الثقة.');
    }

    public function create(): Response
    {
        $this->authorize('landing.trusted.create');

        return Inertia::render('LandingTrust/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('landing.trusted.create');
        $supportsLogo = Schema::hasColumn('landing_trusted_partners', 'logo_path');

        $validated = $request->validateForm([
            'name' => ['required', 'string', 'max:255'],
            'show_name' => ['nullable', 'boolean'],
            'icon' => ['nullable', 'string', 'max:80'],
            // ملاحظة: rule "image" لا يقبل SVG في Laravel، لذلك نعتمد mimes فقط لتجنب رفض صحيح بالخطأ.
            'logo' => $supportsLogo ? ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:3072'] : ['nullable'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'اسم الشريك أو الجهة مطلوب.',
            'logo.mimes' => 'اللوجو يجب أن يكون صورة بصيغة PNG أو JPG أو JPEG أو WEBP أو SVG.',
            'logo.max' => 'حجم اللوجو يجب ألا يتجاوز 3 ميجابايت.',
        ]);

        // الحقل اختياري فقد يغيب عن المدخلات المتحقّقة تماماً (شريك بلوجو فقط بلا أيقونة).
        $validated['icon'] = ($validated['icon'] ?? null) ?: 'tabler-building';
        $validated['show_name'] = $request->boolean('show_name', true);
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['is_active'] = $request->boolean('is_active', true);
        if ($supportsLogo && $request->hasFile('logo')) {
            $validated['logo_path'] = $request->file('logo')->store('landing/trusted-partners', 'public');
        }
        unset($validated['logo']);

        LandingTrustedPartner::create($validated);

        return redirect()
            ->route('landing.trust.index')
            ->with('success', 'تمت إضافة العنصر بنجاح.');
    }

    public function edit(LandingTrustedPartner $partner): Response
    {
        $this->authorize('landing.trusted.edit');

        return Inertia::render('LandingTrust/Edit', [
            'partner' => [
                'id' => $partner->id,
                'name' => $partner->name,
                'show_name' => (bool) ($partner->show_name ?? true),
                'icon' => $partner->icon,
                'logo_url' => $partner->logo_url,
                'sort_order' => $partner->sort_order,
                'is_active' => $partner->is_active,
            ],
        ]);
    }

    public function update(Request $request, LandingTrustedPartner $partner): RedirectResponse
    {
        $this->authorize('landing.trusted.edit');
        $supportsLogo = Schema::hasColumn('landing_trusted_partners', 'logo_path');

        if ($redirect = $this->redirectUnlessTrustTables()) {
            return $redirect;
        }

        $validated = $request->validateForm([
            'name' => ['required', 'string', 'max:255'],
            'show_name' => ['nullable', 'boolean'],
            'icon' => ['nullable', 'string', 'max:80'],
            'logo' => $supportsLogo ? ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:3072'] : ['nullable'],
            'remove_logo' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'اسم الشريك أو الجهة مطلوب.',
            'logo.mimes' => 'اللوجو يجب أن يكون صورة بصيغة PNG أو JPG أو JPEG أو WEBP أو SVG.',
            'logo.max' => 'حجم اللوجو يجب ألا يتجاوز 3 ميجابايت.',
        ]);

        $validated['icon'] = ($validated['icon'] ?? null) ?: 'tabler-building';
        $validated['show_name'] = $request->boolean('show_name', true);
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['is_active'] = $request->boolean('is_active', true);
        if ($supportsLogo && $request->boolean('remove_logo') && is_string($partner->logo_path) && $partner->logo_path !== '') {
            Storage::disk('public')->delete($partner->logo_path);
            $validated['logo_path'] = null;
        }
        if ($supportsLogo && $request->hasFile('logo')) {
            if (is_string($partner->logo_path) && $partner->logo_path !== '') {
                Storage::disk('public')->delete($partner->logo_path);
            }
            $validated['logo_path'] = $request->file('logo')->store('landing/trusted-partners', 'public');
        }
        unset($validated['logo']);
        unset($validated['remove_logo']);

        $partner->update($validated);

        return redirect()
            ->route('landing.trust.index')
            ->with('success', 'تم تحديث العنصر بنجاح.');
    }

    public function destroy(LandingTrustedPartner $partner): RedirectResponse
    {
        $this->authorize('landing.trusted.delete');

        if ($redirect = $this->redirectUnlessTrustTables()) {
            return $redirect;
        }

        if (is_string($partner->logo_path) && $partner->logo_path !== '') {
            Storage::disk('public')->delete($partner->logo_path);
        }
        $partner->delete();

        return redirect()
            ->route('landing.trust.index')
            ->with('success', 'تم حذف العنصر بنجاح.');
    }
}
