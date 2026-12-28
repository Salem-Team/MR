<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NewLeadAssigneeTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_lead_defaults_to_moderator_but_keeps_an_explicit_choice(): void
    {
        $moderator = User::factory()->create(['role' => 'moderator', 'status' => 'active']);
        // التوزيع بالصلاحية لا بالدور: المودريتور يحتاج دوره المزروع
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $moderator->syncRoles([\App\Models\Role::where('slug', 'moderator')->value('id')]);
        $other = User::factory()->create(['role' => 'sales', 'status' => 'active', 'tenant_id' => $moderator->tenant_id]);
        $lead = fn (array $extra) => Client::create(['name' => 'Lead', 'status' => 'active', 'tenant_id' => $moderator->tenant_id] + $extra)->fresh();

        $this->assertSame($moderator->id, $lead([])->assigned_to);
        $this->assertSame($other->id, $lead(['assigned_to' => $other->id])->assigned_to);
    }
}
