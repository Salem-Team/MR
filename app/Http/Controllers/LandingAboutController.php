<?php

namespace App\Http\Controllers;

use App\Models\LandingAboutSetting;
use App\Models\LandingFeatureItem;
use App\Models\LandingProcessStep;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class LandingAboutController extends Controller
{
    private function tablesExist(): bool
    {
        return Schema::hasTable('landing_about_settings')
            && Schema::hasTable('landing_feature_items');
    }

    private function processTableExists(): bool
    {
        return Schema::hasTable('landing_process_steps');
    }

    private function redirectUnlessTables(): ?RedirectResponse
    {
        if ($this->tablesExist()) {
            return null;
        }

        return redirect()
            ->route('landing.about.index')
            ->with('error', 'جداول محتوى الصفحة الرئيسية غير مهيأة. نفّذ: php artisan migrate');
    }

    /**
     * @return array<string, mixed>
     */
    private function fallbackSection(): array
    {
        return LandingAboutSetting::defaultAttributes();
    }

    /**
     * @return list<array{id: int, icon: string, title: string, description: string|null, sort_order: int, is_active: bool}>
     */
    private function mapFeatures()
    {
        return LandingFeatureItem::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(static function (LandingFeatureItem $row): array {
                return [
                    'id' => $row->id,
                    'icon' => $row->icon,
                    'title' => $row->title,
                    'description' => $row->description,
                    'sort_order' => $row->sort_order,
                    'is_active' => $row->is_active,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int, icon: string, title: string, description: string|null, sort_order: int, is_active: bool}>
     */
    private function mapProcessSteps(): array
    {
        if (! $this->processTableExists()) {
            return [];
        }

        return LandingProcessStep::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(static function (LandingProcessStep $row): array {
                return [
                    'id' => $row->id,
                    'icon' => $row->icon,
                    'title' => $row->title,
                    'description' => $row->description,
                    'sort_order' => $row->sort_order,
                    'is_active' => $row->is_active,
                ];
            })
            ->values()
            ->all();
    }

    public function index(): Response
    {
        $this->authorize('landing.about.view');

        if (! $this->tablesExist()) {
            return Inertia::render('LandingAbout/Index', [
                'section' => $this->fallbackSection(),
                'features' => [],
                'processSteps' => [],
                'aboutTablesReady' => false,
                'processTablesReady' => false,
            ]);
        }

        $section = LandingAboutSetting::instance();

        return Inertia::render('LandingAbout/Index', [
            'section' => $section->toPublicPayload(),
            'features' => $this->mapFeatures(),
            'processSteps' => $this->mapProcessSteps(),
            'aboutTablesReady' => true,
            'processTablesReady' => $this->processTableExists(),
        ]);
    }

    public function updateSection(Request $request): RedirectResponse
    {
        $this->authorize('landing.about.edit');

        if ($redirect = $this->redirectUnlessTables()) {
            return $redirect;
        }

        $validated = $request->validateForm([
            'is_visible' => ['required', 'boolean'],
            'why_is_visible' => ['required', 'boolean'],
            'eyebrow' => ['required', 'string', 'max:120'],
            'title' => ['required', 'string', 'max:200'],
            'subtitle' => ['nullable', 'string', 'max:300'],
            'body' => ['nullable', 'string', 'max:5000'],
            'cta_label' => ['nullable', 'string', 'max:120'],
            'cta_href' => ['nullable', 'string', 'max:255'],
            'visual_brand_label' => ['nullable', 'string', 'max:120'],
            'visual_tagline' => ['nullable', 'string', 'max:160'],
            'highlights' => ['nullable', 'array', 'max:6'],
            'highlights.*.icon' => ['nullable', 'string', 'max:80'],
            'highlights.*.label' => ['required_with:highlights', 'string', 'max:120'],
            'why_eyebrow' => ['required', 'string', 'max:120'],
            'why_title' => ['required', 'string', 'max:200'],
            'why_subtitle' => ['nullable', 'string', 'max:400'],
            'hero_title' => ['nullable', 'string', 'max:200'],
            'hero_subtitle' => ['nullable', 'string', 'max:500'],
            'hero_cta_primary_label' => ['nullable', 'string', 'max:120'],
            'hero_cta_primary_href' => ['nullable', 'string', 'max:255'],
            'hero_cta_secondary_label' => ['nullable', 'string', 'max:120'],
            'hero_cta_secondary_href' => ['nullable', 'string', 'max:255'],
            'services_eyebrow' => ['nullable', 'string', 'max:120'],
            'services_title' => ['nullable', 'string', 'max:200'],
            'services_subtitle' => ['nullable', 'string', 'max:400'],
            'services_cta_label' => ['nullable', 'string', 'max:120'],
            'process_eyebrow' => ['nullable', 'string', 'max:120'],
            'process_title' => ['nullable', 'string', 'max:200'],
            'process_subtitle' => ['nullable', 'string', 'max:400'],
            'cta_title' => ['nullable', 'string', 'max:200'],
            'cta_subtitle' => ['nullable', 'string', 'max:400'],
            'cta_button_label' => ['nullable', 'string', 'max:120'],
            'cta_button_href' => ['nullable', 'string', 'max:255'],
            'contact_eyebrow' => ['nullable', 'string', 'max:120'],
            'contact_title' => ['nullable', 'string', 'max:200'],
            'contact_subtitle' => ['nullable', 'string', 'max:400'],
            'contact_form_intro' => ['nullable', 'string', 'max:300'],
            'sticky_cta_text' => ['nullable', 'string', 'max:200'],
            'articles_eyebrow' => ['nullable', 'string', 'max:120'],
        ], [
            'eyebrow.required' => 'شارة قسم من نحن مطلوبة.',
            'title.required' => 'عنوان قسم من نحن مطلوب.',
            'why_eyebrow.required' => 'شارة قسم لماذا نحن مطلوبة.',
            'why_title.required' => 'عنوان قسم لماذا نحن مطلوب.',
        ]);

        $highlights = [];
        foreach ($validated['highlights'] ?? [] as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $highlights[] = [
                'icon' => trim((string) ($row['icon'] ?? '')) ?: 'tabler-circle-check',
                'label' => $label,
            ];
        }

        $section = LandingAboutSetting::instance();
        $payload = [
            'is_visible' => $validated['is_visible'],
            'eyebrow' => $validated['eyebrow'],
            'title' => $validated['title'],
            'subtitle' => $validated['subtitle'] ?? null,
            'body' => $validated['body'] ?? null,
            'cta_label' => $validated['cta_label'] ?? null,
            'cta_href' => $validated['cta_href'] ?? null,
            'visual_brand_label' => $validated['visual_brand_label'] ?? null,
            'highlights' => $highlights,
            'why_eyebrow' => $validated['why_eyebrow'],
            'why_title' => $validated['why_title'],
            'why_subtitle' => $validated['why_subtitle'] ?? null,
        ];

        $optionalKeys = [
            'why_is_visible',
            'visual_tagline',
            'hero_title',
            'hero_subtitle',
            'hero_cta_primary_label',
            'hero_cta_primary_href',
            'hero_cta_secondary_label',
            'hero_cta_secondary_href',
            'services_eyebrow',
            'services_title',
            'services_subtitle',
            'services_cta_label',
            'process_eyebrow',
            'process_title',
            'process_subtitle',
            'cta_title',
            'cta_subtitle',
            'cta_button_label',
            'cta_button_href',
            'contact_eyebrow',
            'contact_title',
            'contact_subtitle',
            'contact_form_intro',
            'sticky_cta_text',
            'articles_eyebrow',
        ];

        foreach ($optionalKeys as $key) {
            if (! Schema::hasColumn('landing_about_settings', $key)) {
                continue;
            }
            if (array_key_exists($key, $validated)) {
                $payload[$key] = $validated[$key];
            }
        }

        $section->update($payload);

        return redirect()
            ->route('landing.about.index')
            ->with('success', 'تم حفظ محتوى الصفحة الرئيسية بنجاح.');
    }

    public function create(): Response
    {
        $this->authorize('landing.about.create');

        return Inertia::render('LandingAbout/Create', ['kind' => 'feature']);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('landing.about.create');

        if ($redirect = $this->redirectUnlessTables()) {
            return $redirect;
        }

        $validated = $request->validateForm([
            'icon' => ['nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'title.required' => 'عنوان الميزة مطلوب.',
        ]);

        LandingFeatureItem::create([
            'icon' => $validated['icon'] ?: 'tabler-award',
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('landing.about.index')
            ->with('success', 'تمت إضافة ميزة «لماذا نحن».');
    }

    public function edit(LandingFeatureItem $feature): Response
    {
        $this->authorize('landing.about.edit');

        return Inertia::render('LandingAbout/Edit', [
            'kind' => 'feature',
            'feature' => [
                'id' => $feature->id,
                'icon' => $feature->icon,
                'title' => $feature->title,
                'description' => $feature->description,
                'sort_order' => $feature->sort_order,
                'is_active' => $feature->is_active,
            ],
        ]);
    }

    public function update(Request $request, LandingFeatureItem $feature): RedirectResponse
    {
        $this->authorize('landing.about.edit');

        if ($redirect = $this->redirectUnlessTables()) {
            return $redirect;
        }

        $validated = $request->validateForm([
            'icon' => ['nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'title.required' => 'عنوان الميزة مطلوب.',
        ]);

        $feature->update([
            'icon' => $validated['icon'] ?: 'tabler-award',
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('landing.about.index')
            ->with('success', 'تم تحديث الميزة.');
    }

    public function destroy(LandingFeatureItem $feature): RedirectResponse
    {
        $this->authorize('landing.about.delete');

        if ($redirect = $this->redirectUnlessTables()) {
            return $redirect;
        }

        $feature->delete();

        return redirect()
            ->route('landing.about.index')
            ->with('success', 'تم حذف الميزة.');
    }

    public function createProcess(): Response
    {
        $this->authorize('landing.about.create');

        return Inertia::render('LandingAbout/Create', ['kind' => 'process']);
    }

    public function storeProcess(Request $request): RedirectResponse
    {
        $this->authorize('landing.about.create');

        if (! $this->processTableExists()) {
            return redirect()
                ->route('landing.about.index')
                ->with('error', 'جدول خطوات العمل غير مهيأ. نفّذ: php artisan migrate');
        }

        $validated = $request->validateForm([
            'icon' => ['nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'title.required' => 'عنوان الخطوة مطلوب.',
        ]);

        LandingProcessStep::create([
            'icon' => $validated['icon'] ?: 'tabler-circle-check',
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('landing.about.index')
            ->with('success', 'تمت إضافة خطوة العمل.');
    }

    public function editProcess(LandingProcessStep $step): Response
    {
        $this->authorize('landing.about.edit');

        return Inertia::render('LandingAbout/Edit', [
            'kind' => 'process',
            'feature' => [
                'id' => $step->id,
                'icon' => $step->icon,
                'title' => $step->title,
                'description' => $step->description,
                'sort_order' => $step->sort_order,
                'is_active' => $step->is_active,
            ],
        ]);
    }

    public function updateProcess(Request $request, LandingProcessStep $step): RedirectResponse
    {
        $this->authorize('landing.about.edit');

        if (! $this->processTableExists()) {
            return redirect()
                ->route('landing.about.index')
                ->with('error', 'جدول خطوات العمل غير مهيأ. نفّذ: php artisan migrate');
        }

        $validated = $request->validateForm([
            'icon' => ['nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'title.required' => 'عنوان الخطوة مطلوب.',
        ]);

        $step->update([
            'icon' => $validated['icon'] ?: 'tabler-circle-check',
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('landing.about.index')
            ->with('success', 'تم تحديث خطوة العمل.');
    }

    public function destroyProcess(LandingProcessStep $step): RedirectResponse
    {
        $this->authorize('landing.about.delete');

        if (! $this->processTableExists()) {
            return redirect()
                ->route('landing.about.index')
                ->with('error', 'جدول خطوات العمل غير مهيأ.');
        }

        $step->delete();

        return redirect()
            ->route('landing.about.index')
            ->with('success', 'تم حذف خطوة العمل.');
    }
}
