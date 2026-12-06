<?php

declare(strict_types=1);

namespace Tests\Feature\Site;

use App\Models\LandingTrustedPartner;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * شعارات الشركاء تُرفع على قرص public، فيجب أن تُبنى روابطها من نفس القرص.
 * القرص الافتراضي هو local (‎storage/app/private‎)، ولأنه بلا مفتاح url يعيد نفس البادئة
 * ‎/storage‎ بالمصادفة — فيبدو الرابط صحيحاً وهو يشير لمجلد آخر. لذا نضبط رابطاً مميزاً
 * لقرص public في الاختبار حتى يفشل فوراً أي رجوع للقرص الافتراضي.
 */
final class TrustedPartnerLogoUrlTest extends TestCase
{
    use RefreshDatabase;

    private const CDN = 'https://cdn.example.test/storage';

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

    private function usePublicDiskCdnUrl(): void
    {
        config([
            'filesystems.default' => 'local',
            'filesystems.disks.public.url' => self::CDN,
        ]);
        Storage::forgetDisk('public');
    }

    public function test_model_builds_logo_url_from_public_disk(): void
    {
        $this->usePublicDiskCdnUrl();

        $partner = LandingTrustedPartner::create([
            'name' => 'شريك للاختبار',
            'logo_path' => 'landing/trusted-partners/logo.png',
        ]);

        $this->assertSame(self::CDN.'/landing/trusted-partners/logo.png', $partner->logo_url);
    }

    public function test_public_landing_payload_builds_logo_url_from_public_disk(): void
    {
        $this->usePublicDiskCdnUrl();

        LandingTrustedPartner::query()->delete();
        LandingTrustedPartner::create([
            'name' => 'شريك على اللاندينغ',
            'logo_path' => 'landing/trusted-partners/logo.png',
            'is_active' => true,
        ]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pages/front-pages/landing-page/index')
                ->where('landingTrustedPartners.0.logo_url', self::CDN.'/landing/trusted-partners/logo.png'));
    }

    public function test_uploaded_logo_is_readable_from_the_disk_its_url_points_to(): void
    {
        Storage::fake('public');

        $this->actingAsSuperAdmin()
            ->post('/landing/trust/partners', [
                'name' => 'شريك مرفوع',
                'logo' => UploadedFile::fake()->image('partner.png', 240, 96),
            ])
            ->assertRedirect();

        $partner = LandingTrustedPartner::query()->where('name', 'شريك مرفوع')->firstOrFail();

        $this->assertNotNull($partner->logo_path);
        Storage::disk('public')->assertExists((string) $partner->logo_path);

        // الرابط المنشور لا بد أن يعيد نفس المسار الموجود فعلياً على القرص العام.
        $urlPath = (string) parse_url((string) $partner->logo_url, PHP_URL_PATH);

        $this->assertSame((string) $partner->logo_path, Str::after($urlPath, '/storage/'));
    }
}
