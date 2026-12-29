<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\Project;
use App\Models\ProjectAttachment;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use Illuminate\Support\Collection;

class UserProfileProjectsTabDataService
{
    /**
     * معرفات المشاريع التي يشارك فيها المستخدم (فريق / مدير / منشئ).
     *
     * @return list<int>
     */
    public function getProjectIdsForUser(User $user): array
    {
        $userId = $user->id;

        return Project::query()
            ->where(function ($q) use ($userId) {
                $q->where('project_manager_id', $userId)
                    ->orWhere('created_by', $userId)
                    ->orWhereHas('teamMembers', fn ($q) => $q->where('users.id', $userId));
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * بيانات تبويب "المشاريع" للموظف: مشاريعي، ملفاتي، الفريق، الاتصالات، المستندات
     */
    public function getDataForUser(User $user): array
    {
        $userId = $user->id;

        $projectIds = $this->getProjectIdsForUser($user);

        $projects = Project::with(['client:id,name,phone,email', 'projectManager:id,name'])
            ->whereIn('id', $projectIds)
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'code' => $p->code,
                'status' => $p->status,
                'progress' => $p->progress,
                'client' => $p->client ? [
                    'id' => $p->client->id,
                    'name' => $p->client->name,
                    'phone' => $p->client->phone,
                    'email' => $p->client->email,
                ] : null,
            ]);

        // ملفاتي = المهام المعينة لي فقط (كل المهام المعينة لي)
        $myTasks = Task::with(['project:id,name,code', 'assignedUser:id,name'])
            ->where('assigned_to', $userId)
            ->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'status' => $t->status,
                'progress' => $t->progress,
                'project' => $t->project ? ['id' => $t->project->id, 'name' => $t->project->name, 'code' => $t->project->code] : null,
            ]);

        // الفريق: من يعمل معي على نفس المشاريع/الملفات (أعضاء فريق المشروع الذين معي في نفس المشروع، ولو نفس المهمة = معي في الملف)
        $teamWithMe = $this->buildTeamWithMe($userId, $projectIds, $myTasks);

        // الاتصالات: أرقام وعناوين عملاء المشاريع اللي أنا شغال عليها
        $contacts = $this->buildContacts($projectIds);

        // المستندات: مرفقات مهامي + مرفقات مشاريعي + مستندات عملاء مشاريعي
        $documents = $this->buildDocuments($userId, $projectIds, $myTasks);

        return [
            'projects' => $projects,
            'my_tasks' => $myTasks,
            'team_with_me' => $teamWithMe,
            'contacts' => $contacts,
            'documents' => $documents,
        ];
    }

    private function buildTeamWithMe(int $userId, array $projectIds, Collection $myTasks): array
    {
        $out = [];

        foreach ($projectIds as $projectId) {
            $project = Project::with([
                'teamMembers:id,name,email,phone',
                'projectManager:id,name,email,phone',
                'tasks' => fn ($q) => $q->whereNotNull('assigned_to')->select('id', 'name', 'project_id', 'assigned_to'),
            ])->find($projectId);
            if (! $project) {
                continue;
            }

            $mergeUser = function (User $member) use ($userId, $project, &$out): void {
                if ($member->id === $userId) {
                    return;
                }
                $key = 'u_'.$member->id;
                if (! isset($out[$key])) {
                    $out[$key] = [
                        'user' => [
                            'id' => $member->id,
                            'name' => $member->name,
                            'email' => $member->email,
                            'phone' => $member->phone,
                        ],
                        'project_names' => [],
                        'shared_projects' => [],
                        'tasks_in_common' => [],
                    ];
                }
                if (! in_array($project->name, $out[$key]['project_names'], true)) {
                    $out[$key]['project_names'][] = $project->name;
                }
                $sp = ['id' => $project->id, 'name' => $project->name, 'code' => $project->code];
                $exists = false;
                foreach ($out[$key]['shared_projects'] as $p) {
                    if (($p['id'] ?? null) === $project->id) {
                        $exists = true;
                        break;
                    }
                }
                if (! $exists) {
                    $out[$key]['shared_projects'][] = $sp;
                }
                foreach ($project->tasks->where('assigned_to', $member->id) as $t) {
                    $out[$key]['tasks_in_common'][] = [
                        'task_id' => $t->id,
                        'task_name' => $t->name,
                        'project_name' => $project->name,
                    ];
                }
            };

            foreach ($project->teamMembers as $member) {
                $mergeUser($member);
            }

            if ($project->projectManager) {
                $mergeUser($project->projectManager);
            }
        }

        return array_values($out);
    }

    private function buildContacts(array $projectIds): array
    {
        $clientIds = Project::whereIn('id', $projectIds)->pluck('client_id')->filter()->unique()->values();
        $contacts = [];
        foreach ($clientIds as $cid) {
            $client = Client::find($cid, ['id', 'name', 'company', 'phone', 'email']);
            if (! $client) {
                continue;
            }
            $contacts[] = [
                'type' => 'client',
                'id' => $client->id,
                'name' => $client->name,
                'company' => $client->company,
                'phone' => $client->phone,
                'email' => $client->email,
                'label' => $client->company ?: $client->name,
            ];
        }

        return $contacts;
    }

    private function buildDocuments(int $userId, array $projectIds, Collection $myTasks): array
    {
        $byTask = [];
        $byProject = [];
        $byClient = [];

        $myTaskIds = $myTasks->pluck('id')->toArray();

        // مرفقات المهام (كل مهامي المعينة لي + مهام في مشاريعي)
        $taskIdsForDocs = $myTasks->pluck('id')->toArray();
        $taskIdsInProjects = Task::whereIn('project_id', $projectIds)->pluck('id')->toArray();
        $allRelevantTaskIds = array_unique(array_merge($taskIdsForDocs, $taskIdsInProjects));

        if (! empty($allRelevantTaskIds)) {
            TaskAttachment::with(['task:id,name,project_id', 'task.project:id,name'])
                ->whereIn('task_id', $allRelevantTaskIds)
                ->get()
                ->each(function ($att) use ($myTaskIds, &$byTask, &$byProject) {
                    $task = $att->task;
                    if (! $task || ! $task->project) {
                        return;
                    }
                    $row = [
                        'id' => $att->id,
                        'name' => $att->original_filename ?? $att->filename,
                        'size' => $att->file_size,
                        'size_formatted' => $att->formatted_file_size,
                        'mime_type' => $att->mime_type,
                        'download_url' => route('api.tasks.attachments.download', ['task' => $att->task_id, 'attachment' => $att->id]),
                        'task_id' => $att->task_id,
                        'project_id' => $task->project->id,
                        'project_name' => $task->project->name,
                        'task_name' => $task->name,
                        'is_my_task' => in_array($att->task_id, $myTaskIds),
                    ];
                    $byTask[] = $row;
                });
        }

        // مرفقات المشاريع
        ProjectAttachment::with(['project:id,name'])
            ->whereIn('project_id', $projectIds)
            ->whereNull('design_type')
            ->get()
            ->each(function ($att) use (&$byProject) {
                $byProject[] = [
                    'id' => $att->id,
                    'name' => $att->original_filename ?? $att->filename,
                    'size' => $att->file_size,
                    'size_formatted' => $att->formatted_file_size,
                    'mime_type' => $att->mime_type,
                    'download_url' => route('work.projects.attachments.download', ['project' => $att->project_id, 'attachment' => $att->id]),
                    'project_id' => $att->project_id,
                    'project_name' => $att->project->name ?? '',
                    'source' => 'project',
                ];
            });

        $clientIds = Project::whereIn('id', $projectIds)->pluck('client_id')->filter()->unique();
        ClientDocument::with(['client:id,name'])
            ->whereIn('client_id', $clientIds)
            ->get()
            ->each(function ($doc) use (&$byClient) {
                $byClient[] = [
                    'id' => $doc->id,
                    'name' => $doc->original_filename ?? $doc->filename ?? $doc->name,
                    'size' => $doc->file_size,
                    'size_formatted' => $doc->formatted_file_size,
                    'mime_type' => $doc->mime_type,
                    'download_url' => \Illuminate\Support\Facades\Storage::disk('public')->url($doc->file_path),
                    'client_id' => $doc->client_id,
                    'client_name' => $doc->client->name ?? '',
                    'source' => 'client',
                ];
            });

        return [
            'by_task' => $byTask,
            'by_project' => $byProject,
            'by_client' => $byClient,
        ];
    }
}
