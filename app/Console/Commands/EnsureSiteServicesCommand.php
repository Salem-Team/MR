<?php

namespace App\Console\Commands;

use App\Models\SiteService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill Latin slugs and ensure default public site services exist (SEO /services/{slug}).
 */
class EnsureSiteServicesCommand extends Command
{
    protected $signature = 'site-services:ensure';

    protected $description = 'Backfill site service slugs and create missing default public services';

    /** @var list<array<string, mixed>> */
    private const DEFAULTS = [
        ['title' => 'إدارة العمليات', 'slug' => 'operations', 'description' => 'تنظيم ومتابعة العمليات اليومية بمعايير واضحة وقابلة للقياس.', 'icon' => 'tabler-briefcase', 'category' => 'operations', 'sort_order' => 0],
        ['title' => 'الاستشارات', 'slug' => 'consulting', 'description' => 'حلول استشارية تساعد الفرق على اتخاذ قرارات أفضل ونمو مستدام.', 'icon' => 'tabler-bulb', 'category' => 'consulting', 'sort_order' => 1],
        ['title' => 'التقارير والتحليل', 'slug' => 'reporting', 'description' => 'تقارير ولوحات متابعة تساعد على متابعة الأداء بوضوح.', 'icon' => 'tabler-chart-bar', 'category' => 'operations', 'sort_order' => 2],
        ['title' => 'دعم العملاء', 'slug' => 'customer-support', 'description' => 'قنوات دعم ومتابعة تضمن تجربة سلسة للعملاء والفرق الداخلية.', 'icon' => 'tabler-headset', 'category' => 'support', 'sort_order' => 3],
    ];

    public function handle(): int
    {
        if (! Schema::hasTable('site_services')) {
            $this->error('site_services table missing');

            return self::FAILURE;
        }

        $updated = 0;

        foreach (SiteService::query()->get() as $service) {
            $slug = trim((string) $service->slug);
            if ($slug === '') {
                $service->slug = SiteService::ensureUniqueSlug(
                    SiteService::TITLE_TO_SLUG[$service->title] ?? null,
                    $service->title,
                    $service->id,
                );
            }
            if (! $service->is_active) {
                $service->is_active = true;
            }
            if ($service->isDirty()) {
                $service->save();
                $updated++;
                $this->line("  updated id={$service->id} slug={$service->slug}");
            }
        }

        foreach (self::DEFAULTS as $def) {
            // Match by slug OR title — existing rows may carry auto-transliterated slugs.
            $existing = SiteService::query()
                ->where(function ($q) use ($def) {
                    $q->where('slug', $def['slug'])
                        ->orWhere('title', $def['title']);
                })
                ->orderBy('id')
                ->first();

            if ($existing !== null) {
                $dirty = false;
                if (trim((string) $existing->slug) !== $def['slug']) {
                    $existing->slug = $def['slug'];
                    $dirty = true;
                }
                if (! $existing->is_active) {
                    $existing->is_active = true;
                    $dirty = true;
                }
                if ($dirty) {
                    $existing->save();
                    $updated++;
                    $this->line("  reslugged id={$existing->id} -> {$def['slug']}");
                }

                continue;
            }

            SiteService::create([...$def, 'is_active' => true]);
            $updated++;
            $this->line("  created slug={$def['slug']}");
        }

        $this->info($updated > 0 ? "Done ({$updated} change(s))." : 'Done (already up to date).');

        return self::SUCCESS;
    }
}
