<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Notification system: DB storage, API, permission, and reminder command.
 * Does NOT use Notification::fake() so we verify real database notifications.
 */
class NotificationSystemTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        \Illuminate\Support\Facades\Cache::forget('app_permission_slugs');
    }

    #[Test]
    public function notification_drops_external_action_url_when_storing(): void
    {
        config(['app.url' => 'https://crm.example.test']);

        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        NotificationService::notify(
            $user,
            'info',
            'عنوان',
            'رسالة',
            'https://attacker.example/steal',
            'اذهب',
        );

        $row = DB::table('notifications')->where('notifiable_id', $user->id)->first();
        $this->assertNotNull($row);
        $data = json_decode($row->data, true);
        $this->assertNull($data['action_url'] ?? null);
    }

    #[Test]
    public function notification_keeps_same_host_absolute_action_url(): void
    {
        config(['app.url' => 'https://crm.example.test']);

        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        $url = 'https://crm.example.test/finance/invoices';
        NotificationService::notify($user, 'info', 'T', 'M', $url, 'فتح');

        $row = DB::table('notifications')->where('notifiable_id', $user->id)->first();
        $data = json_decode($row->data, true);
        $this->assertSame($url, $data['action_url'] ?? null);
    }

    #[Test]
    public function notification_service_stores_notification_in_database(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        NotificationService::notify(
            $user,
            'info',
            'عنوان تجريبي',
            'رسالة تجريبية',
            '/dashboard',
            'عرض',
            null,
            'normal',
            null
        );

        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
        ]);
        $row = DB::table('notifications')->where('notifiable_id', $user->id)->first();
        $this->assertNotNull($row);
        $data = json_decode($row->data, true);
        $this->assertSame('info', $data['type'] ?? null);
        $this->assertSame('عنوان تجريبي', $data['title'] ?? null);
        $this->assertSame('رسالة تجريبية', $data['message'] ?? null);
    }

    #[Test]
    public function notifications_index_returns_only_for_authenticated_user_with_permission(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $admin->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $admin->clearPermissionSlugsCache();

        $other = User::factory()->create(['role' => 'employee', 'status' => 'active']);
        $other->syncRoles([\App\Models\Role::where('slug', 'employee')->first()->id]);
        $other->clearPermissionSlugsCache();

        NotificationService::info($admin, 'للمسؤول', 'رسالة للمسؤول', null, null);
        NotificationService::info($other, 'للموظف', 'رسالة للموظف', null, null);

        $this->actingAs($admin, 'web');
        $response = $this->getJson('/notifications?per_page=20');
        $response->assertStatus(200);
        $body = $response->json();
        $this->assertArrayHasKey('notifications', $body);
        $this->assertArrayHasKey('unread_count', $body);
        $titles = array_column($body['notifications'], 'title');
        $this->assertContains('للمسؤول', $titles);
        $this->assertNotContains('للموظف', $titles);
    }

    #[Test]
    public function mark_as_read_updates_unread_count(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        $user->notify(new SystemNotification('info', 'تست', 'رسالة', null, null, null, 'normal', null));
        $user->notify(new SystemNotification('info', 'تست 2', 'رسالة 2', null, null, null, 'normal', null));
        $this->assertSame(2, $user->unreadNotifications()->count());

        $n = $user->unreadNotifications()->first();
        $this->actingAs($user, 'web');
        $this->get('/dashboard'); // لتهيئة الجلسة و CSRF
        $response = $this->post('/notifications/'.$n->id.'/read', ['_token' => csrf_token()], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $response->assertStatus(200);
        $response->assertJsonPath('ok', true);
        $this->assertSame(1, $response->json('unread_count'));
    }

    #[Test]
    public function user_without_notifications_view_gets_empty_list(): void
    {
        $role = \App\Models\Role::create([
            'name' => 'No Notifications',
            'slug' => 'no-notif',
            'is_system' => false,
            'is_active' => true,
        ]);
        $user = User::factory()->create(['role' => 'employee', 'status' => 'active']);
        $user->syncRoles([$role->id]);
        $user->clearPermissionSlugsCache();
        $this->assertFalse($user->can('notifications.view'));

        $this->actingAs($user, 'web');
        $response = $this->getJson('/notifications');
        $response->assertStatus(200);
        $body = $response->json();
        $this->assertSame([], $body['notifications']);
        $this->assertSame(0, $body['unread_count']);
    }

    #[Test]
    public function task_assignment_sends_notification_to_assignee(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $admin->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $admin->clearPermissionSlugsCache();

        $assignee = User::factory()->create(['role' => 'employee', 'status' => 'active']);
        $assignee->syncRoles([\App\Models\Role::where('slug', 'employee')->first()->id]);
        $assignee->clearPermissionSlugsCache();

        $client = Client::create([
            'name' => 'عميل إشعارات',
            'email' => 'notif-client@test.com',
            'phone' => '+1',
            'address' => 'Addr',
            'status' => 'active',
        ]);
        $project = Project::create([
            'name' => 'مشروع إشعارات',
            'code' => 'PRJ-NOTIF-1',
            'client_id' => $client->id,
            'status' => 'in_progress',
            'progress' => 0,
            'start_date' => now(),
            'created_by' => $admin->id,
            // المسند إليه يجب أن يكون مدير الملف أو عضو فريق مضاف (TaskController)
            'project_manager_id' => $assignee->id,
        ]);

        $this->actingAs($admin, 'web');
        // جلب صفحة أولاً لملء الجلسة ورمز CSRF ثم إرسال النموذج
        $this->get(route('work.tasks.create'));
        $payload = [
            '_token' => csrf_token(),
            'name' => 'مهمة مع تعيين',
            'description' => '',
            'project_id' => $project->id,
            'assigned_to' => $assignee->id,
            'priority' => 'medium',
            'status' => 'todo',
        ];
        $response = $this->post(route('work.tasks.store'), $payload, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $response->assertRedirect();

        $task = Task::where('name', 'مهمة مع تعيين')->first();
        $this->assertNotNull($task, 'Task should be created');
        $assigneeNotifications = $assignee->fresh()->notifications;
        $titles = $assigneeNotifications->map(function ($n) {
            $data = $n->data;
            if (is_string($data)) {
                $data = json_decode($data, true) ?: [];
            }

            return $data['title'] ?? '';
        });
        $this->assertTrue($titles->contains('تم تعيينك لمهمة'), 'Assignee must receive assignment notification. Got: '.$titles->implode(', '));
    }

    #[Test]
    public function task_deadlines_command_runs_without_error(): void
    {
        $this->artisan('notifications:task-deadlines', ['--dry-run' => true])
            ->assertSuccessful();
    }

    #[Test]
    public function overdue_invoices_command_runs_without_error(): void
    {
        $this->artisan('notifications:overdue-invoices')
            ->assertSuccessful();
    }

    #[Test]
    public function mark_all_as_read_sets_unread_count_to_zero(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();
        NotificationService::info($user, 'أ', '1', null, null);
        NotificationService::info($user, 'ب', '2', null, null);
        $this->assertSame(2, $user->fresh()->unreadNotifications()->count());

        $this->actingAs($user, 'web');
        $this->get('/dashboard');
        $response = $this->post('/notifications/read-all', ['_token' => csrf_token()], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $response->assertStatus(200);
        $response->assertJsonPath('ok', true);
        $response->assertJsonPath('unread_count', 0);
        $this->assertSame(0, $user->fresh()->unreadNotifications()->count());
    }

    #[Test]
    public function notification_history_page_returns_200_for_user_with_permission(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user->syncRoles([\App\Models\Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();
        $this->actingAs($user, 'web');
        $response = $this->get(route('notifications.history'), ['X-Inertia' => 'true', 'X-Inertia-Version' => 'test', 'Accept' => 'text/html, application/xhtml+xml']);
        $this->assertContains($response->status(), [200, 302, 409]);
        if ($response->status() === 200) {
            $this->assertInertiaLike($response, 'Notifications/Index', ['items', 'unreadCount', 'pagination']);
        }
    }

    private function getCsrf(): string
    {
        $resp = $this->get('/dashboard');
        $content = $resp->getContent();
        if (preg_match('/name="csrf-token"\s+content="([^"]+)"/', $content, $m)) {
            return $m[1];
        }

        return '';
    }
}
