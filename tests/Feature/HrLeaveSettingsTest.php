<?php

namespace Tests\Feature;

use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\LeaveTypesSeeder;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Finance\FinanceAuditTestCase;

class HrLeaveSettingsTest extends FinanceAuditTestCase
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

    private function payload(array $extra = []): array
    {
        return $extra + ['name_ar' => 'إجازة دراسية', 'max_days_per_year' => 10, 'is_paid' => false, 'requires_attachment' => true, 'is_active' => true];
    }

    public function test_only_settings_editors_can_change_leave_types(): void
    {
        $viewer = $this->userWith(['settings.system.view']);
        $this->actingAs($viewer)->get('/hr/leave-types')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('SystemSettings/LeaveTypes')->where('canEdit', false));
        $this->actingAs($viewer)->postJson('/hr/leave-types', $this->payload())->assertForbidden();
        $this->actingAs($this->userWith([]))->getJson('/hr/leave-types')->assertForbidden();

        $editor = $this->userWith(['settings.system.view', 'settings.system.edit']);
        $this->actingAs($editor)->post('/hr/leave-types', $this->payload())->assertSessionHasNoErrors();
        $type = LeaveType::where('name_ar', 'إجازة دراسية')->sole();
        $this->assertFalse($type->is_paid);
        $this->assertTrue($type->requires_attachment);

        $this->actingAs($editor)->put("/hr/leave-types/{$type->id}", $this->payload(['max_days_per_year' => 366]))
            ->assertSessionHasErrors('max_days_per_year');
    }

    public function test_changing_days_updates_this_year_balances_and_keeps_used_days(): void
    {
        $editor = $this->userWith(['settings.system.view', 'settings.system.edit']);
        $type = LeaveType::create(['name' => 'Annual X', 'max_days_per_year' => 21]);
        $row = fn (int $year) => LeaveBalance::create(['user_id' => $editor->id, 'leave_type_id' => $type->id, 'year' => $year,
            'total_allocated' => 24, 'used' => 5, 'remaining' => 19, 'carried_forward' => 3]);
        $current = $row((int) now()->year);
        $past = $row((int) now()->year - 1);

        $this->actingAs($editor)->put("/hr/leave-types/{$type->id}", $this->payload(['max_days_per_year' => 30]))->assertSessionHasNoErrors();
        $this->assertSame([33, 5, 28, 3], array_values($current->fresh()->only('total_allocated', 'used', 'remaining', 'carried_forward')));
        $this->assertSame(24, $past->fresh()->total_allocated);

        $this->actingAs($editor)->put("/hr/leave-types/{$type->id}", $this->payload(['max_days_per_year' => 0]))->assertSessionHasNoErrors();
        $this->assertSame([3, 5, -2], array_values($current->fresh()->only('total_allocated', 'used', 'remaining')));
    }

    public function test_rerunning_the_seeder_keeps_edited_values(): void
    {
        $this->seed(LeaveTypesSeeder::class);
        LeaveType::where('name', 'Annual Leave')->update(['max_days_per_year' => 30]);
        $this->seed(LeaveTypesSeeder::class);
        $this->assertSame(30, LeaveType::where('name', 'Annual Leave')->value('max_days_per_year'));
    }
}
