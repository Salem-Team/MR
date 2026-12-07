<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Project;
use App\Models\User;

class UserProfileConnectionsTabDataService
{
    public function __construct(
        private UserProfileProjectsTabDataService $projectsTab
    ) {}

    /**
     * جهات اتصال مجمّعة: زملاء على المشاريع، عملاء، إدارة (سوبر أدمن / أدمن).
     *
     * @return array{categories: list<array<string, mixed>>, stats: array<string, int>}
     */
    public function getDataForUser(User $user): array
    {
        $userId = $user->id;
        $projectIds = $this->projectsTab->getProjectIdsForUser($user);

        $colleagues = $this->buildColleaguesFromProjects($userId, $projectIds);
        $clients = $this->buildClientContacts($projectIds);
        $admins = $this->buildAdminContacts($user);

        $categories = [
            [
                'key' => 'colleagues',
                'title' => 'زملاء على المشاريع',
                'subtitle' => 'من يعمل معك على نفس المشاريع',
                'icon' => 'tabler-users-group',
                'color' => 'primary',
                'contacts' => $colleagues,
            ],
            [
                'key' => 'clients',
                'title' => 'عملاء المشاريع',
                'subtitle' => 'جهات الاتصال الرسمية لعملاء المشاريع التي تشارك فيها',
                'icon' => 'tabler-building-community',
                'color' => 'success',
                'contacts' => $clients,
            ],
            [
                'key' => 'admins',
                'title' => 'الإدارة والدعم',
                'subtitle' => 'مديرو النظام للتواصل عند الحاجة',
                'icon' => 'tabler-shield-check',
                'color' => 'secondary',
                'contacts' => $admins,
            ],
        ];

        return [
            'categories' => $categories,
            'stats' => [
                'projects_count' => count($projectIds),
                'colleagues_count' => count($colleagues),
                'clients_count' => count($clients),
                'admins_count' => count($admins),
            ],
        ];
    }

    /**
     * @param  list<int>  $projectIds
     * @return list<array<string, mixed>>
     */
    private function buildColleaguesFromProjects(int $userId, array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }

        $seen = [];
        $out = [];

        foreach ($projectIds as $projectId) {
            $project = Project::with([
                'teamMembers:id,name,email,phone',
                'projectManager:id,name,email,phone',
            ])->find($projectId);
            if (! $project) {
                continue;
            }

            $add = function (User $u) use ($userId, $project, &$seen, &$out): void {
                if ($u->id === $userId) {
                    return;
                }
                $key = $u->id;
                if (! isset($seen[$key])) {
                    $seen[$key] = [
                        'id' => $u->id,
                        'kind' => 'user',
                        'name' => $u->name,
                        'subtitle' => $u->email ?? '',
                        'phone' => $u->phone,
                        'email' => $u->email,
                        'role_label' => $this->userRoleLabel($u),
                        'shared_projects' => [],
                    ];
                }
                $sp = ['id' => $project->id, 'name' => $project->name, 'code' => $project->code];
                $dup = false;
                foreach ($seen[$key]['shared_projects'] as $p) {
                    if (($p['id'] ?? null) === $project->id) {
                        $dup = true;
                        break;
                    }
                }
                if (! $dup) {
                    $seen[$key]['shared_projects'][] = $sp;
                }
            };

            foreach ($project->teamMembers as $m) {
                $add($m);
            }
            if ($project->projectManager) {
                $add($project->projectManager);
            }
        }

        foreach ($seen as $row) {
            $names = array_map(fn ($p) => $p['name'] ?? '', $row['shared_projects']);
            $row['project_names_line'] = implode('، ', array_filter($names));
            $out[] = $row;
        }

        usort($out, fn ($a, $b) => strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));

        return $out;
    }

    /**
     * @param  list<int>  $projectIds
     * @return list<array<string, mixed>>
     */
    private function buildClientContacts(array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }

        $clientIds = Project::whereIn('id', $projectIds)->pluck('client_id')->filter()->unique()->values();
        $out = [];

        foreach ($clientIds as $cid) {
            $client = Client::query()->find($cid, ['id', 'name', 'company', 'phone', 'email']);
            if (! $client) {
                continue;
            }
            $out[] = [
                'id' => $client->id,
                'kind' => 'client',
                'name' => $client->name,
                'subtitle' => $client->company ?: 'عميل',
                'phone' => $client->phone,
                'email' => $client->email,
                'role_label' => 'عميل',
                'shared_projects' => Project::query()
                    ->whereIn('id', $projectIds)
                    ->where('client_id', $client->id)
                    ->get(['id', 'name', 'code'])
                    ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'code' => $p->code])
                    ->values()
                    ->all(),
                'project_names_line' => '',
            ];
        }

        foreach ($out as &$row) {
            $names = array_map(fn ($p) => $p['name'] ?? '', $row['shared_projects']);
            $row['project_names_line'] = implode('، ', array_filter($names));
        }
        unset($row);

        usort($out, fn ($a, $b) => strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildAdminContacts(User $current): array
    {
        $q = User::query()
            ->where('id', '!=', $current->id)
            ->where('status', 'active')
            ->where(function ($sub) {
                $sub->whereRaw('LOWER(COALESCE(role, "")) IN (?, ?)', ['superadmin', 'admin'])
                    ->orWhereHas('roles', fn ($r) => $r->whereIn('slug', ['superadmin', 'admin']));
            })
            ->orderBy('name');

        if ($current->tenant_id) {
            $q->where('tenant_id', $current->tenant_id);
        }

        return $q->get(['id', 'name', 'email', 'phone', 'role'])
            ->map(function (User $u) {
                return [
                    'id' => $u->id,
                    'kind' => 'admin',
                    'name' => $u->name,
                    'subtitle' => $u->email ?? '',
                    'phone' => $u->phone,
                    'email' => $u->email,
                    'role_label' => $this->userRoleLabel($u),
                    'shared_projects' => [],
                    'project_names_line' => '',
                ];
            })
            ->values()
            ->all();
    }

    private function userRoleLabel(User $u): string
    {
        $role = strtolower((string) ($u->role ?? ''));

        return match ($role) {
            'superadmin' => 'مدير نظام',
            'admin' => 'مدير',
            'staff' => 'موظف إداري',
            'employee' => 'موظف',
            'hr' => 'موارد بشرية',
            'client' => 'عميل',
            'partner' => 'شريك',
            default => $u->role ? (string) $u->role : 'مستخدم',
        };
    }
}
