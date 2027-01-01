<?php

namespace Tests\Feature;

use App\Models\PenaltyType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Finance\FinanceAuditTestCase;

class FinanceSettingsPageTest extends FinanceAuditTestCase
{
    private function userWith(array $slugs): User
    {
        $role = Role::create(['name' => 'r', 'slug' => 'r'.uniqid(), 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active', 'tenant_id' => $this->tenant]);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    public function test_finance_settings_needs_system_settings_view(): void
    {
        $this->actingAs($this->userWith([]))->get('/finance/settings')->assertForbidden();

        $this->actingAs($this->userWith(['settings.system.view']))->get('/finance/settings')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Finance/Settings', false)
                ->has('fields', count(config('module_settings.accounting.fields')))
                ->where('links', fn ($links) => collect($links)->pluck('href')->contains('/system/settings/modules/tax_invoice'))
                ->where('canEdit', false));
    }

    public function test_hr_settings_shows_penalty_types_only_to_penalty_managers(): void
    {
        PenaltyType::create(['name' => 'تأخير', 'is_active' => true]);
        $page = '/hr/settings?category=organization';

        $this->actingAs($this->userWith(['hr.settings.manage']))->get($page)->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('access.penaltyTypes.view', false)->has('data.penaltyTypes', 0));

        $this->actingAs($this->userWith(['hr.settings.manage', 'hr.penalties.view', 'hr.penalties.manage']))->get($page)->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('access.penaltyTypes.view', true)->where('data.penaltyTypes', fn ($types) => collect($types)->pluck('name')->contains('تأخير')));
    }
}
