<?php

namespace App\Support;

use App\Models\Contract;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Permission-scoped Eloquent builders for CRM work entities (projects, tasks, contracts).
 * Single source of truth for dashboard + work-counter reconcile — keep in sync with RBAC.
 */
final class DashboardWorkScopeQueries
{
    public static function projectsQuery(User $user, ?int $clientId, bool $canViewProjects = true): Builder
    {
        if (! $canViewProjects) {
            return Project::query()->whereRaw('1 = 0');
        }
        $q = Project::query();
        if ($user->role === 'client') {
            $clientId ? $q->where('client_id', $clientId) : $q->whereRaw('1 = 0');
        } elseif (! $user->isSuperAdminOrAdmin() && ! $user->hasPermission('work.projects.view')) {
            $q->whereRaw('1 = 0');
        } elseif (! $user->isSuperAdminOrAdmin()) {
            $q->where(function ($query) use ($user) {
                $query->whereHas('teamMembers', fn ($q2) => $q2->where('users.id', $user->id))
                    ->orWhere('project_manager_id', $user->id)
                    ->orWhere('created_by', $user->id);
            });
        }

        return $q;
    }

    public static function tasksQuery(User $user, ?int $clientId, bool $canViewTasks = true): Builder
    {
        if (! $canViewTasks) {
            return Task::query()->whereRaw('1 = 0');
        }
        $q = Task::query();
        if ($user->role === 'client') {
            $clientId ? $q->whereHas('project', fn ($q2) => $q2->where('client_id', $clientId)) : $q->whereRaw('1 = 0');
        } elseif (! $user->isSuperAdminOrAdmin() && ! $user->hasPermission('work.tasks.view')) {
            $q->whereRaw('1 = 0');
        } elseif (! $user->isSuperAdminOrAdmin()) {
            $q->where(function ($query) use ($user) {
                $query->where('assigned_to', $user->id)
                    ->orWhereHas('project', function ($q2) use ($user) {
                        $q2->where(function ($q3) use ($user) {
                            $q3->whereHas('teamMembers', fn ($q4) => $q4->where('users.id', $user->id))
                                ->orWhere('project_manager_id', $user->id)
                                ->orWhere('created_by', $user->id);
                        });
                    });
            });
        }

        return $q;
    }

    public static function contractsQuery(User $user, ?int $clientId, bool $canViewContracts = true): Builder
    {
        if (! $canViewContracts) {
            return Contract::query()->whereRaw('1 = 0');
        }
        $q = Contract::query();
        if ($user->role === 'client') {
            $clientId ? $q->where('client_id', $clientId) : $q->whereRaw('1 = 0');
        } elseif (! $user->isSuperAdminOrAdmin() && ! $user->hasPermission('work.contracts.view')) {
            $q->whereRaw('1 = 0');
        } elseif (! $user->isSuperAdminOrAdmin()) {
            $q->whereHas('client', function ($query) use ($user) {
                $query->whereHas('projects', function ($q2) use ($user) {
                    $q2->where(function ($q3) use ($user) {
                        $q3->whereHas('teamMembers', fn ($q4) => $q4->where('users.id', $user->id))
                            ->orWhere('project_manager_id', $user->id)
                            ->orWhere('created_by', $user->id);
                    });
                });
            });
        }

        return $q;
    }
}
