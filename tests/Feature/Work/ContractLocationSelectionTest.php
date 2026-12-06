<?php

declare(strict_types=1);

namespace Tests\Feature\Work;

use App\Models\Branch;
use App\Models\Contract;
use App\Models\Role;
use App\Models\SiteContactInfo;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * موقع التعاقد: اختيار من مواقعنا (فرع / موقع معلن) أو إدخال يدوي.
 */
final class ContractLocationSelectionTest extends TestCase
{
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

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'create_mode' => 'full',
            'subject' => 'عقد اختبار الموقع',
            'party_type' => 'template',
            'type' => 'service',
            'currency' => 'EGP',
            'status' => 'draft',
        ], $overrides);
    }

    #[Test]
    public function create_page_exposes_our_locations(): void
    {
        Branch::query()->create(['name' => 'الفرع الرئيسي', 'code' => 'HQ', 'address' => '12 شارع النيل', 'is_active' => true]);
        SiteContactInfo::query()->create([
            'type' => SiteContactInfo::TYPE_BRANCH,
            'label' => 'فرع المعادي',
            'value' => '5 شارع 9، المعادي',
            'is_active' => true,
        ]);

        $response = $this->actingAsSuperAdmin()->get('/work/contracts/create');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Work/Contracts/Create')
            ->has('location_options.branches', 1)
            ->has('location_options.sites', 1));
    }

    #[Test]
    public function branch_selection_fills_location_snapshot(): void
    {
        $branch = Branch::query()->create([
            'name' => 'الفرع الرئيسي',
            'code' => 'HQ',
            'address' => '12 شارع النيل',
            'is_active' => true,
        ]);

        $this->actingAsSuperAdmin()
            ->post('/work/contracts', $this->payload([
                'location_type' => 'branch',
                'location_id' => $branch->id,
            ]))
            ->assertRedirect(route('work.contracts.index'));

        $contract = Contract::query()->latest('id')->firstOrFail();
        $this->assertSame('branch', $contract->location_type);
        $this->assertSame($branch->id, (int) $contract->location_id);
        $this->assertSame('الفرع الرئيسي — 12 شارع النيل', $contract->title);
    }

    #[Test]
    public function site_selection_fills_address_and_map_link(): void
    {
        $site = SiteContactInfo::query()->create([
            'type' => SiteContactInfo::TYPE_BRANCH,
            'label' => 'فرع المعادي',
            'value' => '5 شارع 9، المعادي',
            'value_extra' => 'https://maps.google.com/?q=maadi',
            'is_active' => true,
        ]);

        $this->actingAsSuperAdmin()
            ->post('/work/contracts', $this->payload([
                'location_type' => 'site',
                'location_id' => $site->id,
            ]))
            ->assertRedirect(route('work.contracts.index'));

        $contract = Contract::query()->latest('id')->firstOrFail();
        $this->assertSame('site', $contract->location_type);
        $this->assertSame('فرع المعادي — 5 شارع 9، المعادي', $contract->title);
        $this->assertSame('https://maps.google.com/?q=maadi', $contract->location_link);
    }

    #[Test]
    public function typed_address_is_kept_when_a_saved_location_is_chosen(): void
    {
        $branch = Branch::query()->create(['name' => 'الفرع الرئيسي', 'address' => '12 شارع النيل', 'is_active' => true]);

        $this->actingAsSuperAdmin()
            ->post('/work/contracts', $this->payload([
                'location_type' => 'branch',
                'location_id' => $branch->id,
                'title' => 'الفرع الرئيسي — الدور الثالث',
            ]))
            ->assertRedirect(route('work.contracts.index'));

        $contract = Contract::query()->latest('id')->firstOrFail();
        $this->assertSame('الفرع الرئيسي — الدور الثالث', $contract->title);
        $this->assertSame($branch->id, (int) $contract->location_id);
    }

    #[Test]
    public function manual_location_is_stored_without_a_linked_record(): void
    {
        $this->actingAsSuperAdmin()
            ->post('/work/contracts', $this->payload([
                'location_type' => 'manual',
                'title' => 'مقر العميل — 3 شارع الجمهورية',
                'location_link' => 'https://maps.google.com/?q=custom',
            ]))
            ->assertRedirect(route('work.contracts.index'));

        $contract = Contract::query()->latest('id')->firstOrFail();
        $this->assertSame('manual', $contract->location_type);
        $this->assertNull($contract->location_id);
        $this->assertSame('مقر العميل — 3 شارع الجمهورية', $contract->title);
    }

    #[Test]
    public function saved_source_without_a_selection_falls_back_to_manual(): void
    {
        $this->actingAsSuperAdmin()
            ->post('/work/contracts', $this->payload([
                'location_type' => 'branch',
                'title' => 'عنوان حر',
            ]))
            ->assertRedirect(route('work.contracts.index'));

        $contract = Contract::query()->latest('id')->firstOrFail();
        $this->assertSame('manual', $contract->location_type);
        $this->assertNull($contract->location_id);
    }

    #[Test]
    public function contract_without_any_location_stays_empty(): void
    {
        $this->actingAsSuperAdmin()
            ->post('/work/contracts', $this->payload())
            ->assertRedirect(route('work.contracts.index'));

        $contract = Contract::query()->latest('id')->firstOrFail();
        $this->assertNull($contract->location_type);
        $this->assertNull($contract->location_id);
    }

    #[Test]
    public function unknown_location_id_is_rejected(): void
    {
        $this->actingAsSuperAdmin()
            ->post('/work/contracts', $this->payload([
                'location_type' => 'branch',
                'location_id' => 999999,
            ]))
            ->assertSessionHasErrors('location_id');
    }

    #[Test]
    public function inactive_branch_cannot_be_linked(): void
    {
        $branch = Branch::query()->create(['name' => 'فرع مغلق', 'address' => 'عنوان', 'is_active' => false]);

        $this->actingAsSuperAdmin()
            ->post('/work/contracts', $this->payload([
                'location_type' => 'branch',
                'location_id' => $branch->id,
            ]))
            ->assertSessionHasErrors('location_id');
    }
}
