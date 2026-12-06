<?php

use App\Models\Project;
use App\Services\ProjectChatAuthorizationService;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('dashboard.tenant.{tenantKey}', function ($user, string $tenantKey) {
    $uid = $user->tenant_id !== null ? (string) $user->tenant_id : '0';

    return $uid === (string) $tenantKey || $user->isSuperAdmin();
});

Broadcast::channel('calendar.tenant.{tenantKey}', function ($user, string $tenantKey) {
    if (! $user->can('calendar.view')) {
        return false;
    }
    $uid = $user->tenant_id !== null ? (string) $user->tenant_id : '0';

    return $uid === (string) $tenantKey || $user->isSuperAdmin();
});

Broadcast::channel('project-chat.{projectId}', function ($user, string $projectId) {
    // Resolve without tenant scope: HTTP middleware may set a default tenant while the row is still null-scoped.
    $project = Project::query()->withoutGlobalScope('tenant')->find((int) $projectId);
    if (! $project) {
        return false;
    }

    $requestTenantId = request()->attributes->get('tenant_id');
    $effectiveTenant = $user->tenant_id !== null
        ? (int) $user->tenant_id
        : ($requestTenantId !== null ? (int) $requestTenantId : null);
    if (
        $effectiveTenant !== null
        && $project->tenant_id !== null
        && (int) $project->tenant_id !== $effectiveTenant
    ) {
        return false;
    }

    if (! ProjectChatAuthorizationService::canAccessProject($user, $project)) {
        return false;
    }

    return ['id' => $user->id, 'name' => $user->name];
});
