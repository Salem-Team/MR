<?php

namespace App\Http\Controllers;

use App\Models\LandingFooterSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class LandingFooterSettingController extends Controller
{
    private function tablesExist(): bool
    {
        return Schema::hasTable('landing_footer_settings');
    }

    public function index(): Response
    {
        $this->authorize('landing.footer.view');

        if (! $this->tablesExist()) {
            return Inertia::render('LandingFooter/Index', [
                'settings' => LandingFooterSetting::defaultPublicPayload(),
                'footerTablesReady' => false,
            ]);
        }

        $s = LandingFooterSetting::instance();

        return Inertia::render('LandingFooter/Index', [
            'settings' => [
                'map_enabled' => $s->map_enabled,
                'map_height_px' => $s->map_height_px,
                'map_embed_url' => $s->map_embed_url ?? '',
                'map_external_url' => $s->map_external_url ?? '',
                'footer_tagline' => $s->footer_tagline ?? '',
                'footer_intro' => $s->footer_intro ?? '',
                'heading_about' => $s->heading_about ?? '',
                'heading_services' => $s->heading_services ?? '',
                'heading_quick_links' => $s->heading_quick_links ?? '',
                'heading_contact' => $s->heading_contact ?? '',
                'show_vendor_credit' => $s->show_vendor_credit,
            ],
            'footerTablesReady' => true,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize('landing.footer.edit');

        if (! $this->tablesExist()) {
            return redirect()
                ->route('landing.footer.index')
                ->with('error', 'جدول إعدادات الفوتر غير موجود. نفّذ: php artisan migrate');
        }

        $validated = $request->validate([
            'map_enabled' => ['required', 'boolean'],
            'map_height_px' => ['required', 'integer', 'min:200', 'max:900'],
            'map_embed_url' => ['nullable', 'string', 'max:8000'],
            'map_external_url' => ['nullable', 'string', 'max:2048', 'url'],
            'footer_tagline' => ['nullable', 'string', 'max:500'],
            'footer_intro' => ['nullable', 'string', 'max:5000'],
            'heading_about' => ['nullable', 'string', 'max:120'],
            'heading_services' => ['nullable', 'string', 'max:120'],
            'heading_quick_links' => ['nullable', 'string', 'max:120'],
            'heading_contact' => ['nullable', 'string', 'max:120'],
            'show_vendor_credit' => ['required', 'boolean'],
        ], [
            'map_external_url.url' => 'رابط الخريطة الخارجي يجب أن يكون عنوان https صالحاً.',
        ]);

        $embed = trim((string) ($validated['map_embed_url'] ?? ''));
        if ($embed !== '' && ! str_starts_with($embed, 'https://')) {
            return redirect()
                ->back()
                ->withErrors(['map_embed_url' => 'رابط التضمين يجب أن يبدأ بـ https:// (مثال: خرائط Google أو OpenStreetMap embed).'])
                ->withInput();
        }

        $validated['map_embed_url'] = $embed === '' ? null : $embed;
        $validated['map_external_url'] = filled($validated['map_external_url'] ?? null)
            ? $validated['map_external_url']
            : null;
        foreach (['footer_tagline', 'footer_intro', 'heading_about', 'heading_services', 'heading_quick_links', 'heading_contact'] as $k) {
            $v = trim((string) ($validated[$k] ?? ''));
            $validated[$k] = $v === '' ? null : $v;
        }

        LandingFooterSetting::query()->updateOrCreate(
            ['id' => 1],
            $validated
        );

        return redirect()
            ->route('landing.footer.index')
            ->with('success', 'تم حفظ إعدادات الفوتر والخريطة.');
    }
}
