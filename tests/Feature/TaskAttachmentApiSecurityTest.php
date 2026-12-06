<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TaskAttachmentApiSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
    }

    private function adminUser(): User
    {
        $user = User::where('email', 'admin@demo.com')->first();
        $user->syncRoles([Role::where('slug', 'admin')->first()->id]);
        $user->clearPermissionSlugsCache();

        return $user;
    }

    private function makeTaskForAdmin(): Task
    {
        $project = Project::create([
            'name' => 'P-ATT',
            'code' => 'P-ATT-'.uniqid(),
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);

        return Task::create([
            'name' => 'T-ATT',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'todo',
            'created_by' => $this->adminUser()->id,
        ]);
    }

    #[Test]
    public function guest_cannot_toggle_task_attachment_completion(): void
    {
        $task = $this->makeTaskForAdmin();
        $att = TaskAttachment::create([
            'task_id' => $task->id,
            'filename' => 'f1.bin',
            'original_filename' => 'f1.bin',
            'file_path' => "task-attachments/{$task->id}/f1.bin",
            'file_size' => 1,
            'mime_type' => 'application/pdf',
            'uploaded_by' => $this->adminUser()->id,
            'is_completed' => false,
        ]);

        $response = $this->post(route('api.tasks.attachments.toggle-completion', [
            'task' => $task->id,
            'attachment' => $att->id,
        ]));

        $response->assertRedirect(route('login'));
    }

    #[Test]
    public function toggle_attachment_returns_404_when_attachment_belongs_to_other_task(): void
    {
        $taskA = $this->makeTaskForAdmin();
        $taskB = $this->makeTaskForAdmin();
        $attOnA = TaskAttachment::create([
            'task_id' => $taskA->id,
            'filename' => 'a.bin',
            'original_filename' => 'a.bin',
            'file_path' => "task-attachments/{$taskA->id}/a.bin",
            'file_size' => 1,
            'mime_type' => 'application/pdf',
            'uploaded_by' => $this->adminUser()->id,
            'is_completed' => false,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->from('/work/tasks/'.$taskB->id)->post(route('api.tasks.attachments.toggle-completion', [
            'task' => $taskB->id,
            'attachment' => $attOnA->id,
        ]));

        $response->assertNotFound();
        $this->assertFalse($attOnA->fresh()->is_completed);
    }

    #[Test]
    public function admin_can_toggle_task_attachment_completion_when_ids_match(): void
    {
        $task = $this->makeTaskForAdmin();
        $att = TaskAttachment::create([
            'task_id' => $task->id,
            'filename' => 'ok.bin',
            'original_filename' => 'ok.bin',
            'file_path' => "task-attachments/{$task->id}/ok.bin",
            'file_size' => 1,
            'mime_type' => 'application/pdf',
            'uploaded_by' => $this->adminUser()->id,
            'is_completed' => false,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->from('/work/tasks/'.$task->id)->post(route('api.tasks.attachments.toggle-completion', [
            'task' => $task->id,
            'attachment' => $att->id,
        ]));

        $response->assertRedirect();
        $this->assertTrue($att->fresh()->is_completed);
    }

    #[Test]
    public function download_attachment_returns_404_when_file_missing_on_disk(): void
    {
        $task = $this->makeTaskForAdmin();
        $att = TaskAttachment::create([
            'task_id' => $task->id,
            'filename' => 'missing.bin',
            'original_filename' => 'missing.bin',
            'file_path' => "task-attachments/{$task->id}/definitely-not-on-disk-".uniqid('', true).'.bin',
            'file_size' => 1,
            'mime_type' => 'application/pdf',
            'uploaded_by' => $this->adminUser()->id,
            'is_completed' => false,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(route('api.tasks.attachments.download', [
            'task' => $task->id,
            'attachment' => $att->id,
        ]));

        $response->assertNotFound();
        $this->assertSame(0, (int) $att->fresh()->view_count);
    }

    #[Test]
    public function view_attachment_returns_404_when_file_missing_on_disk(): void
    {
        $task = $this->makeTaskForAdmin();
        $att = TaskAttachment::create([
            'task_id' => $task->id,
            'filename' => 'missing-view.bin',
            'original_filename' => 'missing-view.bin',
            'file_path' => "task-attachments/{$task->id}/definitely-not-on-disk-view-".uniqid('', true).'.bin',
            'file_size' => 1,
            'mime_type' => 'application/pdf',
            'uploaded_by' => $this->adminUser()->id,
            'is_completed' => false,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(route('api.tasks.attachments.view', [
            'task' => $task->id,
            'attachment' => $att->id,
        ]));

        $response->assertNotFound();
        $this->assertSame(0, (int) $att->fresh()->view_count);
    }

    #[Test]
    public function head_preflight_does_not_increment_view_count_but_get_does(): void
    {
        $task = $this->makeTaskForAdmin();
        $rel = "task-attachments/{$task->id}/counted.bin";
        Storage::disk('public')->put($rel, 'x');
        $att = TaskAttachment::create([
            'task_id' => $task->id,
            'filename' => 'counted.bin',
            'original_filename' => 'counted.bin',
            'file_path' => $rel,
            'file_size' => 1,
            'mime_type' => 'application/pdf',
            'uploaded_by' => $this->adminUser()->id,
            'is_completed' => false,
        ]);

        $url = route('api.tasks.attachments.view', [
            'task' => $task->id,
            'attachment' => $att->id,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $this->call('HEAD', $url)->assertOk();
        $this->assertSame(0, (int) $att->fresh()->view_count);

        $this->get($url)->assertOk();
        $this->assertSame(1, (int) $att->fresh()->view_count);
    }
}
