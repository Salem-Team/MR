<?php

namespace App\Http\Controllers;

use App\Models\LandingStat;
use App\Models\LandingStatSectionSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class LandingStatsController extends Controller
{
    private function tablesExist(): bool
    {
        return Schema::hasTable('landing_stat_section_settings')
            && Schema::hasTable('landing_stats');
    }

    private function redirectUnlessTables(): ?RedirectResponse
    {
        if ($this->tablesExist()) {
            return null;
        }

        return redirect()
            ->route('landing.stats.index')
            ->with('error', 'جداول قسم الإحصائيات غير مهيأة. نفّذ: php artisan migrate');
    }

    public function index(): Response
    {
        $this->authorize('landing.stats.view');

        if (! $this->tablesExist()) {
            return Inertia::render('LandingStats/Index', [
                'section' => [
                    'is_visible' => true,
                    'eyebrow' => 'إنجازاتنا بالأرقام',
                    'heading' => 'أرقامنا تتحدث',
                    'subheading' => 'ثقة مبنية على سنوات من الإنجازات الحقيقية مع عملائنا',
                    'trust_bar_items' => [
                        ['icon' => 'tabler-shield-check', 'text' => 'عضو في نقابة المحاسبين والمراجعين'],
                        ['icon' => 'tabler-certificate', 'text' => 'معتمدون لدى هيئة الضرائب المصرية'],
                        ['icon' => 'tabler-lock', 'text' => 'سرية تامة لبيانات العملاء'],
                    ],
                ],
                'stats' => [],
                'statsTablesReady' => false,
            ]);
        }

        $section = LandingStatSectionSetting::instance();

        $stats = LandingStat::query()->orderBy('sort_order')->orderBy('id')->get()->map(function (LandingStat $row): array {
            return [
                'id' => $row->id,
                'icon' => $row->icon,
                'value_prefix' => (string) ($row->value_prefix ?? ''),
                'value_number' => $row->value_number !== null ? (float) $row->value_number : null,
                'value_suffix' => (string) ($row->value_suffix ?? ''),
                'value_static' => $row->value_static,
                'title' => $row->title,
                'description' => $row->description,
                'sort_order' => $row->sort_order,
                'is_active' => $row->is_active,
            ];
        })->values();

        return Inertia::render('LandingStats/Index', [
            'section' => [
                'is_visible' => $section->is_visible,
                'eyebrow' => $section->eyebrow,
                'heading' => $section->heading,
                'subheading' => $section->subheading,
                'trust_bar_items' => is_array($section->trust_bar_items) ? $section->trust_bar_items : [],
            ],
            'stats' => $stats,
            'statsTablesReady' => true,
        ]);
    }

    public function updateSection(Request $request): RedirectResponse
    {
        $this->authorize('landing.stats.edit');

        if ($redirect = $this->redirectUnlessTables()) {
            return $redirect;
        }

        $validated = $request->validateForm([
            'is_visible' => ['required', 'boolean'],
            'eyebrow' => ['required', 'string', 'max:120'],
            'heading' => ['required', 'string', 'max:200'],
            'subheading' => ['nullable', 'string', 'max:500'],
            'trust_bar_items' => ['required', 'array', 'min:1', 'max:6'],
            'trust_bar_items.*.icon' => ['nullable', 'string', 'max:80'],
            'trust_bar_items.*.text' => ['required', 'string', 'max:200'],
        ], [
            'eyebrow.required' => 'نص الشارة العلوية مطلوب.',
            'heading.required' => 'عنوان القسم مطلوب.',
            'trust_bar_items.required' => 'عناصر شريط الثقة مطلوبة.',
        ]);

        $section = LandingStatSectionSetting::instance();
        $section->update([
            'is_visible' => $validated['is_visible'],
            'eyebrow' => $validated['eyebrow'],
            'heading' => $validated['heading'],
            'subheading' => $validated['subheading'] ?? null,
            'trust_bar_items' => array_values($validated['trust_bar_items']),
        ]);

        return redirect()
            ->route('landing.stats.index')
            ->with('success', 'تم حفظ إعدادات قسم الإحصائيات وشريط الثقة.');
    }

    public function create(): Response
    {
        $this->authorize('landing.stats.create');

        return Inertia::render('LandingStats/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('landing.stats.create');

        if ($redirect = $this->redirectUnlessTables()) {
            return $redirect;
        }

        $request->merge([
            'value_number' => ($request->input('value_number') === '' || $request->input('value_number') === null)
                ? null
                : $request->input('value_number'),
        ]);

        $validated = $request->validateForm([
            'icon' => ['nullable', 'string', 'max:80'],
            'value_prefix' => ['nullable', 'string', 'max:20'],
            'value_number' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'value_suffix' => ['nullable', 'string', 'max:20'],
            'value_static' => ['nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'title.required' => 'عنوان البطاقة مطلوب.',
        ]);

        if (($validated['value_static'] ?? '') === '' && ($validated['value_number'] ?? null) === null) {
            return back()->withErrors(['value_number' => 'أدخل رقماً للعدّ التصاعدي أو نصاً ثابتاً للقيمة.'])->withInput();
        }

        $validated['icon'] = $validated['icon'] ?: 'tabler-chart-bar';
        $validated['value_prefix'] = $validated['value_prefix'] ?? '';
        $validated['value_suffix'] = $validated['value_suffix'] ?? '';
        $validated['value_static'] = ($validated['value_static'] ?? '') !== '' ? $validated['value_static'] : null;
        $validated['value_number'] = isset($validated['value_number']) && $validated['value_number'] !== ''
            ? $validated['value_number']
            : null;
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['is_active'] = $request->boolean('is_active', true);

        LandingStat::create($validated);

        return redirect()
            ->route('landing.stats.index')
            ->with('success', 'تمت إضافة الإحصائية.');
    }

    public function edit(LandingStat $stat): Response
    {
        $this->authorize('landing.stats.edit');

        return Inertia::render('LandingStats/Edit', [
            'stat' => [
                'id' => $stat->id,
                'icon' => $stat->icon,
                'value_prefix' => (string) ($stat->value_prefix ?? ''),
                'value_number' => $stat->value_number !== null ? (float) $stat->value_number : null,
                'value_suffix' => (string) ($stat->value_suffix ?? ''),
                'value_static' => $stat->value_static,
                'title' => $stat->title,
                'description' => $stat->description,
                'sort_order' => $stat->sort_order,
                'is_active' => $stat->is_active,
            ],
        ]);
    }

    public function update(Request $request, LandingStat $stat): RedirectResponse
    {
        $this->authorize('landing.stats.edit');

        if ($redirect = $this->redirectUnlessTables()) {
            return $redirect;
        }

        $request->merge([
            'value_number' => ($request->input('value_number') === '' || $request->input('value_number') === null)
                ? null
                : $request->input('value_number'),
        ]);

        $validated = $request->validateForm([
            'icon' => ['nullable', 'string', 'max:80'],
            'value_prefix' => ['nullable', 'string', 'max:20'],
            'value_number' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'value_suffix' => ['nullable', 'string', 'max:20'],
            'value_static' => ['nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'title.required' => 'عنوان البطاقة مطلوب.',
        ]);

        if (($validated['value_static'] ?? '') === '' && ($validated['value_number'] ?? null) === null) {
            return back()->withErrors(['value_number' => 'أدخل رقماً للعدّ التصاعدي أو نصاً ثابتاً للقيمة.'])->withInput();
        }

        $validated['icon'] = $validated['icon'] ?: 'tabler-chart-bar';
        $validated['value_prefix'] = $validated['value_prefix'] ?? '';
        $validated['value_suffix'] = $validated['value_suffix'] ?? '';
        $validated['value_static'] = ($validated['value_static'] ?? '') !== '' ? $validated['value_static'] : null;
        $validated['value_number'] = isset($validated['value_number']) && $validated['value_number'] !== ''
            ? $validated['value_number']
            : null;
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['is_active'] = $request->boolean('is_active', true);

        $stat->update($validated);

        return redirect()
            ->route('landing.stats.index')
            ->with('success', 'تم تحديث الإحصائية.');
    }

    public function destroy(LandingStat $stat): RedirectResponse
    {
        $this->authorize('landing.stats.delete');

        if ($redirect = $this->redirectUnlessTables()) {
            return $redirect;
        }

        $stat->delete();

        return redirect()
            ->route('landing.stats.index')
            ->with('success', 'تم حذف الإحصائية.');
    }
}
