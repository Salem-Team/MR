<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProjectChatNotificationPreferenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function employee(string $email): User
    {
        $user = User::where('email', $email)->first();
        $user->syncRoles([Role::where('slug', 'employee')->first()->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    #[Test]
    public function recipient_with_notify_project_chat_disabled_gets_no_database_notification(): void
    {
        $alice = $this->employee('employee@demo.com');
        $bob = $this->employee('staff@demo.com');

        $bob->notify_project_chat = false;
        $bob->save();

        $project = Project::create([
            'name' => 'Notify Pref',
            'code' => 'PRJ-NOTIF-1',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $project->teamMembers()->attach([$alice->id, $bob->id]);

        $this->actingAs($alice, 'web');

        $this->postJson(route('work.projects.chat.messages.store', $project), [
            'type' => 'text',
            'body' => 'Hello Bob',
        ])->assertCreated();

        $this->assertSame(
            0,
            (int) \Illuminate\Support\Facades\DB::table('notifications')
                ->where('notifiable_type', User::class)
                ->where('notifiable_id', $bob->id)
                ->count()
        );
    }

    #[Test]
    public function recipient_with_notify_project_chat_true_receives_notification(): void
    {
        $alice = $this->employee('employee@demo.com');
        $bob = $this->employee('staff@demo.com');

        $bob->notify_project_chat = true;
        $bob->save();

        $project = Project::create([
            'name' => 'Notify On',
            'code' => 'PRJ-NOTIF-2',
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $project->teamMembers()->attach([$alice->id, $bob->id]);

        $this->actingAs($alice, 'web');

        $this->postJson(route('work.projects.chat.messages.store', $project), [
            'type' => 'text',
            'body' => 'Ping',
        ])->assertCreated();

        $this->assertGreaterThan(
            0,
            (int) \Illuminate\Support\Facades\DB::table('notifications')
                ->where('notifiable_type', User::class)
                ->where('notifiable_id', $bob->id)
                ->count()
        );
    }
}
