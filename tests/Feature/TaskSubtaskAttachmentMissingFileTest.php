<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskSubtask;
use App\Models\TaskSubtaskAttachment;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TaskSubtaskAttachmentMissingFileTest extends TestCase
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

    private function taskWithSubtask(): array
    {
        $project = Project::create([
            'name' => 'P-SUB-MISS',
            'code' => 'P-SUBM-'.uniqid(),
            'status' => 'in_progress',
            'start_date' => now(),
            'progress' => 0,
        ]);
        $task = Task::create([
            'name' => 'T-SUB-MISS',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'todo',
            'created_by' => $this->adminUser()->id,
        ]);
        $subtask = TaskSubtask::create([
            'task_id' => $task->id,
            'title' => 'Sub',
            'created_by' => $this->adminUser()->id,
            'order_index' => 1,
            'is_completed' => false,
        ]);

        return [$task, $subtask];
    }

    #[Test]
    public function download_returns_404_when_subtask_file_missing_on_disk(): void
    {
        [$task, $subtask] = $this->taskWithSubtask();
        $att = TaskSubtaskAttachment::create([
            'task_subtask_id' => $subtask->id,
            'filename' => 'ghost.bin',
            'original_filename' => 'ghost.bin',
            'file_path' => "task-subtask-attachments/{$subtask->id}/not-on-disk-".uniqid('', true).'.bin',
            'file_size' => 1,
            'mime_type' => 'application/pdf',
            'uploaded_by' => $this->adminUser()->id,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(route('api.tasks.subtasks.attachments.download', [
            'task' => $task->id,
            'subtask' => $subtask->id,
            'attachment' => $att->id,
        ]));

        $response->assertNotFound();
        $this->assertSame(0, (int) $att->fresh()->view_count);
    }

    #[Test]
    public function view_returns_404_when_subtask_file_missing_on_disk(): void
    {
        [$task, $subtask] = $this->taskWithSubtask();
        $att = TaskSubtaskAttachment::create([
            'task_subtask_id' => $subtask->id,
            'filename' => 'ghost-view.bin',
            'original_filename' => 'ghost-view.bin',
            'file_path' => "task-subtask-attachments/{$subtask->id}/not-on-disk-view-".uniqid('', true).'.bin',
            'file_size' => 1,
            'mime_type' => 'application/pdf',
            'uploaded_by' => $this->adminUser()->id,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $response = $this->get(route('api.tasks.subtasks.attachments.view', [
            'task' => $task->id,
            'subtask' => $subtask->id,
            'attachment' => $att->id,
        ]));

        $response->assertNotFound();
        $this->assertSame(0, (int) $att->fresh()->view_count);
    }

    #[Test]
    public function head_preflight_does_not_increment_subtask_attachment_view_count_but_get_does(): void
    {
        [$task, $subtask] = $this->taskWithSubtask();
        $rel = "task-subtask-attachments/{$subtask->id}/counted.bin";
        Storage::disk('public')->put($rel, 'x');
        $att = TaskSubtaskAttachment::create([
            'task_subtask_id' => $subtask->id,
            'filename' => 'counted.bin',
            'original_filename' => 'counted.bin',
            'file_path' => $rel,
            'file_size' => 1,
            'mime_type' => 'application/pdf',
            'uploaded_by' => $this->adminUser()->id,
        ]);

        $url = route('api.tasks.subtasks.attachments.view', [
            'task' => $task->id,
            'subtask' => $subtask->id,
            'attachment' => $att->id,
        ]);

        $this->actingAs($this->adminUser(), 'web');
        $this->call('HEAD', $url)->assertOk();
        $this->assertSame(0, (int) $att->fresh()->view_count);

        $this->get($url)->assertOk();
        $this->assertSame(1, (int) $att->fresh()->view_count);
    }
}
