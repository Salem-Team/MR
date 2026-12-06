<?php

namespace Database\Seeders;

use App\Models\LandingAboutSetting;
use App\Models\LandingFeatureItem;
use App\Models\LandingFooterSetting;
use App\Models\LandingProcessStep;
use App\Models\LandingStat;
use App\Models\LandingStatSectionSetting;
use App\Models\LandingTrustedPartner;
use App\Models\LandingTrustSetting;
use App\Models\SiteContactInfo;
use App\Models\SiteService;
use Illuminate\Database\Seeder;

class SiteContentSeeder extends Seeder
{
    public function run(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('site_contact_infos') || ! \Illuminate\Support\Facades\Schema::hasTable('site_services')) {
            return;
        }

        if (SiteContactInfo::count() === 0) {
            // Neutral placeholders only — tenant contact data comes from CMS / ROOTK sync.
            $contacts = [
                ['type' => 'email', 'label' => null, 'value' => 'contact@example.com', 'value_extra' => null, 'sort_order' => 0, 'is_active' => true],
            ];
            foreach ($contacts as $c) {
                SiteContactInfo::create($c);
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('landing_trust_settings') && LandingTrustSetting::count() === 0) {
            LandingTrustSetting::create([
                'heading' => 'يثق بنا شركات ومؤسسات رائدة',
            ]);
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('landing_trusted_partners')) {
            $mockPartners = [
                ['name' => 'مجموعة الأفق القابضة', 'icon' => 'tabler-building-skyscraper', 'sort_order' => 0, 'is_active' => true, 'show_name' => true],
                ['name' => 'متاجر النخبة', 'icon' => 'tabler-building-store', 'sort_order' => 1, 'is_active' => true, 'show_name' => true],
                ['name' => 'صناعات الوادي', 'icon' => 'tabler-building-factory', 'sort_order' => 2, 'is_active' => true, 'show_name' => true],
                ['name' => 'لوجستيكس النيل', 'icon' => 'tabler-building-warehouse', 'sort_order' => 3, 'is_active' => true, 'show_name' => true],
                ['name' => 'بيت المال للتمويل', 'icon' => 'tabler-building-bank', 'sort_order' => 4, 'is_active' => true, 'show_name' => true],
                ['name' => 'تك سوليوشنز مصر', 'icon' => 'tabler-device-desktop', 'sort_order' => 5, 'is_active' => true, 'show_name' => true],
                ['name' => 'عقارات المدينة الجديدة', 'icon' => 'tabler-home-eco', 'sort_order' => 6, 'is_active' => true, 'show_name' => true],
                ['name' => 'الرحاب للسياحة', 'icon' => 'tabler-plane', 'sort_order' => 7, 'is_active' => true, 'show_name' => true],
            ];

            $hasShowName = \Illuminate\Support\Facades\Schema::hasColumn('landing_trusted_partners', 'show_name');
            if (! $hasShowName) {
                $mockPartners = array_map(static function (array $row): array {
                    unset($row['show_name']);

                    return $row;
                }, $mockPartners);
            }

            $total = LandingTrustedPartner::count();
            $placeholderNames = collect(range(1, 20))->map(fn (int $i) => "شركة {$i}")->all();
            $placeholders = LandingTrustedPartner::query()
                ->whereIn('name', $placeholderNames)
                ->count();

            // Fresh install, or only placeholder rows like «شركة 1»
            if ($total === 0 || ($total > 0 && $placeholders === $total)) {
                if ($total > 0) {
                    LandingTrustedPartner::query()->delete();
                }
                foreach ($mockPartners as $row) {
                    LandingTrustedPartner::create($row);
                }
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('landing_footer_settings')) {
            LandingFooterSetting::instance();
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('landing_stats')) {
            LandingStatSectionSetting::instance();
            if (LandingStat::count() === 0) {
                $statsSeed = [
                    ['icon' => 'tabler-users', 'value_prefix' => '+', 'value_number' => 500, 'value_suffix' => '', 'value_static' => null, 'title' => 'عميل راضٍ', 'description' => 'شركات وأفراد يثقون بنا', 'sort_order' => 0, 'is_active' => true],
                    ['icon' => 'tabler-award', 'value_prefix' => '+', 'value_number' => 10, 'value_suffix' => '', 'value_static' => null, 'title' => 'سنوات خبرة', 'description' => 'في إدارة الأعمال والخدمات المهنية', 'sort_order' => 1, 'is_active' => true],
                    ['icon' => 'tabler-file-invoice', 'value_prefix' => '+', 'value_number' => 5000, 'value_suffix' => '', 'value_static' => null, 'title' => 'مشروع مُنجَز', 'description' => 'عمليات وتقارير ومتابعة بمعايير واضحة', 'sort_order' => 2, 'is_active' => true],
                    ['icon' => 'tabler-heart-handshake', 'value_prefix' => '', 'value_number' => 98, 'value_suffix' => '%', 'value_static' => null, 'title' => 'رضا العملاء', 'description' => 'من عملائنا ينصحون بخدماتنا للآخرين', 'sort_order' => 3, 'is_active' => true],
                ];
                foreach ($statsSeed as $row) {
                    LandingStat::create($row);
                }
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('landing_about_settings')) {
            $about = LandingAboutSetting::instance();
            $defaults = LandingAboutSetting::defaultAttributes();
            $fill = [];
            foreach ([
                'why_is_visible', 'visual_tagline',
                'hero_title', 'hero_subtitle', 'hero_cta_primary_label', 'hero_cta_primary_href',
                'hero_cta_secondary_label', 'hero_cta_secondary_href',
                'services_eyebrow', 'services_title', 'services_subtitle', 'services_cta_label',
                'process_eyebrow', 'process_title', 'process_subtitle',
                'cta_title', 'cta_subtitle', 'cta_button_label', 'cta_button_href',
                'contact_eyebrow', 'contact_title', 'contact_subtitle', 'contact_form_intro',
                'sticky_cta_text', 'articles_eyebrow',
            ] as $key) {
                if (! \Illuminate\Support\Facades\Schema::hasColumn('landing_about_settings', $key)) {
                    continue;
                }
                $current = $about->getAttribute($key);
                if ($current === null || $current === '') {
                    $fill[$key] = $defaults[$key] ?? null;
                }
            }
            if ($fill !== []) {
                $about->update($fill);
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('landing_feature_items') && LandingFeatureItem::count() === 0) {
            foreach (LandingFeatureItem::defaultSeedRows() as $row) {
                LandingFeatureItem::create($row);
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('landing_process_steps') && LandingProcessStep::count() === 0) {
            foreach (LandingProcessStep::defaultSeedRows() as $row) {
                LandingProcessStep::create($row);
            }
        }

        if (SiteService::count() === 0) {
            $services = [
                ['title' => 'إدارة العمليات', 'description' => 'تنظيم ومتابعة العمليات اليومية بمعايير واضحة وقابلة للقياس.', 'icon' => 'tabler-briefcase', 'category' => 'operations', 'sort_order' => 0, 'is_active' => true],
                ['title' => 'الاستشارات', 'description' => 'حلول استشارية تساعد الفرق على اتخاذ قرارات أفضل ونمو مستدام.', 'icon' => 'tabler-bulb', 'category' => 'consulting', 'sort_order' => 1, 'is_active' => true],
                ['title' => 'التقارير والتحليل', 'description' => 'تقارير ولوحات متابعة تساعد على متابعة الأداء بوضوح.', 'icon' => 'tabler-chart-bar', 'category' => 'operations', 'sort_order' => 2, 'is_active' => true],
                ['title' => 'دعم العملاء', 'description' => 'قنوات دعم ومتابعة تضمن تجربة سلسة للعملاء والفرق الداخلية.', 'icon' => 'tabler-headset', 'category' => 'support', 'sort_order' => 3, 'is_active' => true],
            ];
            foreach ($services as $s) {
                SiteService::create($s);
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('resource_articles')) {
            $this->call(ResourceArticlesSeeder::class);
        }
    }
}
