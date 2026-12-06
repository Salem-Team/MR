<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Client;
use App\Models\Project;
use App\Models\Role;
use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Sanctum + web session API edge cases: invalid tokens, guests on hybrid routes.
 */
final class ApiAuthEdgeCasesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function sanctum_rejects_malformed_bearer_token_without_leaking_details(): void
    {
        $response = $this->getJson('/api/v1/projects', [
            'Authorization' => 'Bearer not-a-real-token-'.str_repeat('x', 32),
            'Accept' => 'application/json',
        ]);
        $response->assertUnauthorized();
        $json = $response->json();
        $this->assertIsArray($json);
        $this->assertArrayNotHasKey('password', $json);
        $this->assertArrayNotHasKey('token', $json);
    }

    #[Test]
    public function web_task_json_routes_reject_guests_with_401(): void
    {
        $admin = User::where('email', 'admin@demo.com')->first();
        $role = Role::where('slug', 'admin')->first();
        $admin->syncRoles([$role->id]);
        $admin->clearPermissionSlugsCache();

        $this->actingAs($admin);

        $client = Client::create([
            'name' => 'T Client',
            'email' => 't-'.uniqid().'@test.com',
            'status' => 'active',
        ]);
        $project = Project::create([
            'name' => 'T Proj',
            'code' => 'T-'.uniqid(),
            'client_id' => $client->id,
            'status' => 'planning',
            'start_date' => now()->subDay(),
        ]);
        $task = Task::create([
            'name' => 'T Task',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'todo',
        ]);
        $tag = Tag::firstOrCreate(['name' => 'api-test-tag-'.uniqid()], ['color' => '#000000']);

        Auth::logout();

        $response = $this->postJson("/api/tasks/{$task->id}/tags", ['tag_id' => $tag->id]);
        $response->assertUnauthorized();
    }
}
