<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectCodeAllocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_next_code_counts_projects_hidden_by_the_tenant_scope(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($user);

        $old = Project::create(['code' => 'PRJ-2026-0003', 'name' => 'قديم', 'status' => 'planning', 'start_date' => '2026-01-01']);
        DB::table('projects')->where('id', $old->id)->update(['tenant_id' => null]); // صفوف قديمة بلا شركة

        $this->assertSame('PRJ-2026-0004', Project::allocateNextCode(2026, null));
    }
}
