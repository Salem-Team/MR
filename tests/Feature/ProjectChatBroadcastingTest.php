<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProjectChatBroadcastingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        // NullBroadcaster does not implement /broadcasting/auth (returns null → 500). Use Reverb/Pusher stack locally.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'testing-key',
            'broadcasting.connections.reverb.secret' => 'testing-secret',
            'broadcasting.connections.reverb.app_id' => 'testing',
            'broadcasting.connections.reverb.options' => [
                'host' => '127.0.0.1',
                'port' => 6001,
                'scheme' => 'http',
                'useTLS' => false,
            ],
        ]);

        // Channels were registered at boot on the old default driver; re-bind after switching.
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');
    }

    private function employee(): User
    {
        $user = User::where('email', 'employee@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'employee')->first()->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function partner(): User
    {
        $user = User::where('email', 'partner@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'partner')->first()->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function project_member_can_authorize_private_chat_channel(): void
    {
        $employee = $this->employee();
        $project = Project::create([
            'name' => 'BCast',
            'code' => 'PRJ-BCAST-1',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $project->teamMembers()->attach($employee->id);

        $this->actingAs($employee, 'web');

        $response = $this->postJson('/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-project-chat.'.$project->id,
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['auth']);
    }

    #[Test]
    public function non_member_cannot_authorize_private_chat_channel(): void
    {
        $partner = $this->partner();
        $employee = $this->employee();

        $project = Project::create([
            'name' => 'BCast Deny',
            'code' => 'PRJ-BCAST-2',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $project->teamMembers()->attach($employee->id);

        $this->actingAs($partner, 'web');

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-project-chat.'.$project->id,
        ])->assertForbidden();
    }

    #[Test]
    public function guest_cannot_authorize_broadcasting_channel(): void
    {
        $project = Project::create([
            'name' => 'BCast Guest',
            'code' => 'PRJ-BCAST-3',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-project-chat.'.$project->id,
        ])->assertForbidden();
    }
}
