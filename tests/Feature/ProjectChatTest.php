<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectChatMessage;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProjectChatTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        return $user;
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
    public function assigned_user_can_send_and_list_messages(): void
    {
        $employee = $this->employee();
        $project = Project::create([
            'name' => 'Chat Project',
            'code' => 'PRJ-CHAT-1',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $project->teamMembers()->attach($employee->id);

        $this->actingAs($employee, 'web');

        $this->postJson(route('work.projects.chat.messages.store', $project), [
            'type' => 'text',
            'body' => 'Hello team',
        ])->assertCreated()
            ->assertJsonPath('message.body', 'Hello team');

        $this->getJson(route('work.projects.chat.messages.index', $project))
            ->assertOk()
            ->assertJsonCount(1, 'messages');
    }

    #[Test]
    public function user_not_on_project_cannot_access_chat(): void
    {
        $partner = $this->partner();
        $employee = $this->employee();

        $project = Project::create([
            'name' => 'Isolated',
            'code' => 'PRJ-CHAT-2',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $project->teamMembers()->attach($employee->id);

        $this->actingAs($partner, 'web');

        $this->getJson(route('work.projects.chat.messages.index', $project))
            ->assertForbidden();

        $this->postJson(route('work.projects.chat.messages.store', $project), [
            'type' => 'text',
            'body' => 'Intruder',
        ])->assertForbidden();
    }

    #[Test]
    public function project_manager_can_chat_without_pivot(): void
    {
        $employee = $this->employee();
        $project = Project::create([
            'name' => 'PM Chat',
            'code' => 'PRJ-CHAT-3',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
            'project_manager_id' => $employee->id,
        ]);

        $this->actingAs($employee, 'web');

        $this->postJson(route('work.projects.chat.messages.store', $project), [
            'type' => 'text',
            'body' => 'From PM',
        ])->assertCreated();
    }

    #[Test]
    public function admin_can_post_location_message(): void
    {
        $admin = $this->admin();
        $project = Project::create([
            'name' => 'Admin Chat',
            'code' => 'PRJ-CHAT-4',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);

        $this->actingAs($admin, 'web');

        $this->postJson(route('work.projects.chat.messages.store', $project), [
            'type' => 'location',
            'meta' => ['lat' => 30.0444, 'lng' => 31.2357, 'label' => 'Cairo'],
        ])->assertCreated()
            ->assertJsonPath('message.type', 'location');
    }

    #[Test]
    public function owner_can_soft_delete_message(): void
    {
        $employee = $this->employee();
        $project = Project::create([
            'name' => 'Del Chat',
            'code' => 'PRJ-CHAT-5',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $project->teamMembers()->attach($employee->id);

        $msg = ProjectChatMessage::create([
            'project_id' => $project->id,
            'user_id' => $employee->id,
            'type' => ProjectChatMessage::TYPE_TEXT,
            'body' => 'delete me',
        ]);

        $this->actingAs($employee, 'web');

        $this->deleteJson(route('work.projects.chat.messages.destroy', [$project, $msg]))
            ->assertOk();

        $this->assertSoftDeleted('project_chat_messages', ['id' => $msg->id]);
    }

    #[Test]
    public function chat_upload_rejects_mime_not_allowed_for_declared_type(): void
    {
        $employee = $this->employee();
        $project = Project::create([
            'name' => 'Upload Chat',
            'code' => 'PRJ-CHAT-6',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $project->teamMembers()->attach($employee->id);

        $file = UploadedFile::fake()->create('fake.jpg', 50, 'application/x-php');

        $this->actingAs($employee, 'web');

        $this->post(route('work.projects.chat.upload', $project), [
            'type' => 'image',
            'file' => $file,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    #[Test]
    public function cannot_delete_message_via_wrong_project(): void
    {
        $admin = $this->admin();
        $projectA = Project::create([
            'name' => 'A',
            'code' => 'PRJ-CHAT-7A',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $projectB = Project::create([
            'name' => 'B',
            'code' => 'PRJ-CHAT-7B',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);

        $msg = ProjectChatMessage::create([
            'project_id' => $projectA->id,
            'user_id' => $admin->id,
            'type' => ProjectChatMessage::TYPE_TEXT,
            'body' => 'only on A',
        ]);

        $this->actingAs($admin, 'web');

        $this->deleteJson(route('work.projects.chat.messages.destroy', [$projectB, $msg]))
            ->assertNotFound();
    }

    #[Test]
    public function skip_typing_parameter_does_not_break_messages_index(): void
    {
        $employee = $this->employee();
        $project = Project::create([
            'name' => 'Typing skip',
            'code' => 'PRJ-CHAT-8',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $project->teamMembers()->attach($employee->id);

        $this->actingAs($employee, 'web');

        $url = route('work.projects.chat.messages.index', $project).'?skip_typing=1&per_page=10';
        $this->getJson($url)
            ->assertOk()
            ->assertJsonStructure(['messages', 'typing']);
    }
}
