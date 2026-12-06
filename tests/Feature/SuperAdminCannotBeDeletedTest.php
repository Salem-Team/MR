<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SuperAdminCannotBeDeletedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function superadmin_cannot_be_deleted_via_hr_employees_destroy(): void
    {
        $super = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $super->forceFill(['tenant_id' => 1])->save();

        $actor = User::where('email', 'admin@demo.com')->firstOrFail();
        $actor->forceFill(['tenant_id' => 1])->save();
        $actor->syncRoles([\App\Models\Role::where('slug', 'admin')->firstOrFail()->id]);

        $this->actingAs($actor, 'web');

        $this->delete(route('hr.employees.destroy', $super))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $super->id, 'deleted_at' => null]);
    }
}
