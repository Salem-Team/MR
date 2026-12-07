<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;

/**
 * الوصول للملف والشات: العميل = ملفاته فقط؛ من لديه عرض الملفات = الكل أو المقيّد حسب الدور؛
 * من دون صلاحية work.projects.view يظل بإمكانه الوصول إن كان مدير الملف أو عضو الفريق.
 */
final class ProjectChatAuthorizationService
{
    public static function isDirectProjectMember(User $user, Project $project): bool
    {
        if ($user->role === 'client') {
            return false;
        }

        if ((int) $project->project_manager_id === (int) $user->id) {
            return true;
        }

        return $project->teamMembers()->where('user_id', $user->id)->exists();
    }

    public static function canAccessProject(?User $user, Project $project): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->role === 'client') {
            $clientId = $user->resolveLinkedClientId();

            return $clientId !== null && $clientId > 0 && (int) $project->client_id === $clientId;
        }

        if ($user->hasPermission('work.projects.view')) {
            if ($user->hasRestrictedWorkDataScope()) {
                return self::isDirectProjectMember($user, $project);
            }

            return true;
        }

        return self::isDirectProjectMember($user, $project);
    }

    public static function ensureCanAccessProject(?User $user, Project $project): void
    {
        if ($user === null) {
            abort(401);
        }

        if (! self::canAccessProject($user, $project)) {
            abort(403, 'Unauthorized: لا يمكنك الوصول إلى هذا المشروع.');
        }
    }
}
