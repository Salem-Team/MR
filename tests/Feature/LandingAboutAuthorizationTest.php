<?php

namespace Tests\Feature;

use App\Models\LandingAboutSetting;
use App\Models\LandingFeatureItem;
use App\Models\LandingProcessStep;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LandingAboutAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function actingAsSuperAdmin(): self
    {
        $user = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $role = Role::where('slug', 'superadmin')->firstOrFail();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $this->actingAs($user, 'web');
    }

    public function test_guest_redirected_from_landing_about(): void
    {
        $response = $this->get('/landing/about');
        $response->assertRedirect(route('login'));
    }

    public function test_superadmin_can_open_landing_about_index(): void
    {
        LandingAboutSetting::instance();
        LandingFeatureItem::create(LandingFeatureItem::defaultSeedRows()[0]);
        LandingProcessStep::create(LandingProcessStep::defaultSeedRows()[0]);

        $response = $this->actingAsSuperAdmin()->get('/landing/about');
        $response->assertOk();
        $this->assertInertiaLike($response, 'LandingAbout/Index', [
            'section',
            'features',
            'processSteps',
            'aboutTablesReady',
            'processTablesReady',
        ]);
    }

    public function test_superadmin_can_update_section_copy(): void
    {
        LandingAboutSetting::instance();

        $response = $this->actingAsSuperAdmin()->put('/landing/about/section', [
            'is_visible' => true,
            'why_is_visible' => true,
            'eyebrow' => 'عن المكتب',
            'title' => 'من نحن — محدّث',
            'subtitle' => 'شريك موثوق',
            'body' => 'نص تعريفي محدّث للاختبار.',
            'cta_label' => 'خدماتنا',
            'cta_href' => '#services',
            'visual_brand_label' => null,
            'visual_tagline' => 'محاسبة · ضرائب',
            'highlights' => [
                ['icon' => 'tabler-calculator', 'label' => 'محاسبة'],
            ],
            'why_eyebrow' => 'لماذا نحن',
            'why_title' => 'لماذا تختارنا',
            'why_subtitle' => 'قيمنا',
            'hero_title' => 'عنوان هيرو جديد',
            'hero_subtitle' => 'وصف هيرو',
            'hero_cta_primary_label' => 'تواصل',
            'hero_cta_primary_href' => '#contact',
            'hero_cta_secondary_label' => 'خدمات',
            'hero_cta_secondary_href' => '#services',
            'services_eyebrow' => 'ما نقدّمه',
            'services_title' => 'خدماتنا',
            'services_subtitle' => 'وصف',
            'services_cta_label' => 'احجز',
            'process_eyebrow' => 'منهجيتنا',
            'process_title' => 'خطوات',
            'process_subtitle' => 'وصف',
            'cta_title' => 'ابدأ الآن',
            'cta_subtitle' => 'وصف CTA',
            'cta_button_label' => 'احجز',
            'cta_button_href' => '#contact',
            'contact_eyebrow' => 'تواصل',
            'contact_title' => 'راسلنا',
            'contact_subtitle' => 'وصف',
            'contact_form_intro' => 'املأ النموذج',
            'sticky_cta_text' => 'استشارة مجانية',
            'articles_eyebrow' => 'معرفة',
        ]);

        $response->assertRedirect(route('landing.about.index'));
        $this->assertDatabaseHas('landing_about_settings', [
            'id' => 1,
            'title' => 'من نحن — محدّث',
            'hero_title' => 'عنوان هيرو جديد',
        ]);
    }

    public function test_public_landing_receives_about_payload(): void
    {
        LandingAboutSetting::instance()->update([
            'hero_title' => 'هيرو عام للاختبار',
            'title' => 'من نحن للاختبار',
        ]);
        LandingFeatureItem::create(LandingFeatureItem::defaultSeedRows()[0]);
        LandingProcessStep::create(LandingProcessStep::defaultSeedRows()[0]);

        $response = $this->get('/');
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('pages/front-pages/landing-page/index')
            ->where('landingAboutSection.hero_title', 'هيرو عام للاختبار')
            ->where('landingAboutSection.title', 'من نحن للاختبار')
            ->has('landingFeatureItems')
            ->has('landingProcessSteps'));
    }
}
