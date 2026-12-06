<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * تبويب «الفريق» في الملف الشخصي: زملاء المشروع، أرقام، روابط شات المشروع (نفس محادثة المهام على صفحة المشروع).
 */
class UserProfileTeamsTabDataService
{
    public function __construct(
        private UserProfileProjectsTabDataService $projectsTab
    ) {}

    public function getDataForUser(User $user): array
    {
        $projectIds = $this->projectsTab->getProjectIdsForUser($user);
        if ($projectIds === []) {
            return ['projects' => []];
        }

        $projects = Project::query()
            ->with([
                'teamMembers:id,name,email,phone',
                'projectManager:id,name,email,phone',
            ])
            ->whereIn('id', $projectIds)
            ->orderBy('name')
            ->get();

        $uid = $user->id;
        $out = [];

        foreach ($projects as $project) {
            $colleagues = $this->colleaguesForProject($project, $uid);
            $canOpenChat = ProjectChatAuthorizationService::canAccessProject($user, $project);

            $out[] = [
                'id' => $project->id,
                'name' => $project->name,
                'code' => $project->code,
                'project_url' => url('/work/projects/'.$project->id),
                'project_chat_url' => url('/work/projects/'.$project->id.'#project-chat'),
                'can_open_project_chat' => $canOpenChat,
                'colleagues' => $colleagues,
            ];
        }

        return ['projects' => $out];
    }

    /**
     * @return list<array{id: int, name: string, email: string|null, phone: string|null, role_label: string}>
     */
    private function colleaguesForProject(Project $project, int $excludeUserId): array
    {
        $byId = [];

        if ($project->projectManager) {
            $pm = $project->projectManager;
            $byId[$pm->id] = [
                'id' => $pm->id,
                'name' => $pm->name,
                'email' => $pm->email,
                'phone' => $pm->phone,
                'role_label' => 'مدير المشروع',
            ];
        }

        foreach ($project->teamMembers as $m) {
            $isPm = (int) $project->project_manager_id === (int) $m->id;
            if (! isset($byId[$m->id])) {
                $byId[$m->id] = [
                    'id' => $m->id,
                    'name' => $m->name,
                    'email' => $m->email,
                    'phone' => $m->phone,
                    'role_label' => $isPm ? 'مدير المشروع' : 'عضو الفريق',
                ];
            } elseif ($isPm) {
                $byId[$m->id]['role_label'] = 'مدير المشروع';
            }
        }

        return Collection::make($byId)
            ->filter(fn (array $row) => (int) $row['id'] !== $excludeUserId)
            ->values()
            ->all();
    }
}
