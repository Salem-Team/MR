<?php

namespace Tests\Feature;

use App\Models\Roadmap;
use App\Models\User;
use Tests\TestCase;

class RoadmapRouteSmokeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        \Illuminate\Support\Facades\Cache::forget('app_permission_slugs');
    }

    private function actingAsAdmin(): self
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $role = \App\Models\Role::where('slug', 'admin')->first();
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();

        return $this->actingAs($user, 'web');
    }

    public function test_roadmap_index_returns_200(): void
    {
        $this->actingAsAdmin()
            ->get(route('work.roadmap.index'))
            ->assertOk();
    }

    public function test_roadmap_show_scoped_phase_update_returns_404_for_other_roadmap(): void
    {
        $this->actingAsAdmin();

        $r1 = Roadmap::create([
            'name' => 'R1',
            'description' => null,
            'type' => 'company',
            'project_id' => null,
            'status' => 'draft',
            'progress' => 0,
            'start_date' => now()->toDateString(),
            'end_date' => null,
            'created_by' => User::first()->id,
        ]);
        $r2 = Roadmap::create([
            'name' => 'R2',
            'description' => null,
            'type' => 'company',
            'project_id' => null,
            'status' => 'draft',
            'progress' => 0,
            'start_date' => now()->toDateString(),
            'end_date' => null,
            'created_by' => User::first()->id,
        ]);

        $phase = $r2->phases()->create([
            'name' => 'P',
            'description' => null,
            'target_date' => now()->addWeek()->toDateString(),
            'progress' => 0,
            'status' => 'pending',
            'order' => 1,
        ]);

        $this->get(route('work.roadmap.index'));
        $this->put(route('work.roadmap.phases.update', [$r1, $phase]), [
            '_token' => csrf_token(),
            'name' => 'Hacked',
            'description' => '',
            'target_date' => now()->addDays(2)->toDateString(),
        ])->assertNotFound();
    }
}
