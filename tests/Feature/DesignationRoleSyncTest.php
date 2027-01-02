<?php

namespace Tests\Feature;

use App\Models\Designation;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DesignationRoleSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function title(string $name, ?string $nameAr = null): Designation
    {
        return Designation::create(['name' => $name, 'name_ar' => $nameAr, 'level' => 'junior'])->fresh();
    }

    private function role(string $slug): Role
    {
        return Role::where('slug', $slug)->firstOrFail();
    }

    private function slugsOf(User $user): array
    {
        return $user->roles()->pluck('slug')->sort()->values()->all();
    }

    private function actor(string $slug): User
    {
        $user = User::factory()->create(['role' => $slug, 'permissions' => ['hr.employees.create', 'hr.employees.edit']]);
        $user->assignRole($this->role($slug)->id);

        return $user;
    }

    private function payload(array $extra = []): array
    {
        return $extra + [
            'name' => 'New Hire', 'email' => 'hire@example.test', 'password' => 'password123',
            'role' => 'employee', 'status' => 'active', 'phone' => '01000000000', 'date_of_birth' => '1990-01-01', 'experience_years' => 3, 'marital_status' => 'single', 'gender' => 'male',
        ];
    }

    public function test_designation_and_role_stay_in_sync(): void
    {
        $title = $this->title('Surveyor', 'مساح');
        $role = $title->role;
        $this->assertSame(['surveyor', 'Surveyor', 'مساح'], [$role->slug, $role->name, $role->name_ar]);
        $this->assertEqualsCanonicalizing(
            $this->role('employee')->permissions()->pluck('slug')->all(),
            $role->permissions()->pluck('slug')->all()
        );

        $title->update(['name' => 'Land Surveyor']);
        $this->assertSame('Land Surveyor', $role->fresh()->name);
        $role->fresh()->update(['name_ar' => 'مساح أراضي']);
        $this->assertSame('مساح أراضي', $title->fresh()->name_ar);

        $title->delete();
        $this->assertSoftDeleted($role);
        // The soft-deleted slug stays taken, and an Arabic name still gets a slug.
        $this->assertSame('surveyor_2', $this->title('Surveyor')->role->slug);
        $this->assertNotSame('', $this->title('فني')->role->slug);
        $this->assertNotContains($this->title('Owner')->role->slug, ['owner', 'super_admin']);

        $custom = Role::create(['name' => 'Driver', 'slug' => 'driver']);
        $this->assertNotNull($custom->designation);
        $custom->delete();
        $this->assertNull(Designation::where('name', 'Driver')->first());
    }

    public function test_excluded_roles_get_no_job_title(): void
    {
        foreach (['superadmin', 'admin', 'client', 'employee', 'branch_manager'] as $slug) {
            $this->assertNull($this->role($slug)->designation, $slug);
        }
    }

    public function test_user_role_and_designation_follow_each_other(): void
    {
        $a = $this->title('Alpha');
        $b = $this->title('Beta');
        $user = User::factory()->create(['role' => 'employee']);
        $user->assignRole($this->role('employee')->id);

        $user->update(['designation_id' => $a->id]);
        $this->assertSame(['alpha', 'employee'], $this->slugsOf($user));
        $user->update(['designation_id' => $b->id]);
        $this->assertSame(['beta', 'employee'], $this->slugsOf($user));
        $user->update(['designation_id' => null]);
        $this->assertSame(['employee'], $this->slugsOf($user));

        $user->assignRole($a->role_id);
        $this->assertSame($a->id, $user->fresh()->designation_id);
        $user->removeRole($a->role_id);
        $this->assertNull($user->fresh()->designation_id);

        // A workflow job title also becomes the primary role, which lead distribution reads.
        $moderator = $this->role('moderator')->designation ?? $this->title('Moderator');
        $user->update(['designation_id' => $moderator->id]);
        $this->assertSame('moderator', $user->fresh()->role);
    }

    public function test_delete_is_refused_while_in_use(): void
    {
        $title = $this->title('Alpha');
        User::factory()->create(['designation_id' => $title->id]);
        $this->actingAs($this->actor('superadmin'));

        $this->delete(route('hr.designations.destroy', $title))->assertSessionHas('error');
        $this->delete(route('roles.destroy', $title->role))->assertSessionHas('error');
        $this->assertNotSoftDeleted($title);
        $this->assertNotSoftDeleted($title->role);
    }

    public function test_employee_form_keeps_job_role_and_blocks_escalation(): void
    {
        $title = $this->title('Alpha');
        $this->actingAs($this->actor('superadmin'))
            ->post(route('hr.employees.store'), $this->payload(['designation_id' => $title->id]))
            ->assertSessionHasNoErrors();
        $user = User::where('email', 'hire@example.test')->firstOrFail();
        $this->assertSame(['alpha', 'employee'], $this->slugsOf($user));

        $this->put(route('hr.employees.update', $user), $this->payload(['designation_id' => $title->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame(['alpha', 'employee'], $this->slugsOf($user));
        $this->assertSame($title->id, $user->fresh()->designation_id);

        // An "accountant" title outranks an "employee" actor, exactly like the role field.
        $high = $this->title('Accountant');
        $this->assertSame('accountant', $high->role->slug);
        $this->actingAs($this->actor('employee'))
            ->put(route('hr.employees.update', $user), $this->payload(['designation_id' => $high->id]))
            ->assertRedirectContains('/unauthorized');
        $this->assertSame($title->id, $user->fresh()->designation_id);
    }

    public function test_saving_an_employee_keeps_what_was_blocked_for_them(): void
    {
        $user = User::factory()->create(['email' => 'hire@example.test', 'role' => 'employee', 'permissions' => ['hr.employees.view', '!hr.employees.edit']]);
        $save = fn (array $chosen) => $this->actingAs($this->actor('admin'))->put(route('hr.employees.update', $user), $this->payload(['permissions' => $chosen]))->assertSessionHasNoErrors();

        $save(['hr.employees.view']);
        $this->assertSame(['hr.employees.view', '!hr.employees.edit'], $user->fresh()->permissions);
        $save(['hr.employees.view', 'hr.employees.edit']);
        $this->assertSame(['hr.employees.view', 'hr.employees.edit'], $user->fresh()->permissions);
    }

    public function test_command_links_existing_data_without_detaching(): void
    {
        $title = Designation::withoutEvents(fn () => Designation::create(['name' => 'Legacy', 'level' => 'junior']));
        $user = User::factory()->create(['role' => 'employee']);
        DB::table('users')->where('id', $user->id)->update(['designation_id' => $title->id]);
        $user->roles()->attach($this->role('sales')->id);
        $solo = User::factory()->create(['role' => 'moderator']);
        $solo->roles()->attach($this->role('moderator')->id);

        $this->artisan('rbac:sync-job-titles', ['--dry-run' => true])->assertSuccessful()->run();
        $this->assertNull($title->fresh()->role_id);

        $this->artisan('rbac:sync-job-titles')->assertSuccessful()->run();
        $this->artisan('rbac:sync-job-titles')->assertSuccessful()->run();
        $this->assertSame(['legacy', 'sales'], $this->slugsOf($user));
        $this->assertSame($this->role('moderator')->designation->id, $solo->fresh()->designation_id);
        $this->assertSame(1, Designation::where('name', 'Legacy')->count());
    }
}
