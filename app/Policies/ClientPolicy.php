<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;
use App\Support\Security\TenantResourceAccess;

class ClientPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->can('clients.view');
    }

    public function view(User $user, Client $client): bool
    {
        if (! $user->can('clients.view')) {
            return false;
        }

        return TenantResourceAccess::userMayAccessClient($user, $client);
    }

    public function create(User $user): bool
    {
        return $user->can('clients.create');
    }

    public function update(User $user, Client $client): bool
    {
        if (! $user->can('clients.edit')) {
            return false;
        }

        return TenantResourceAccess::userMayAccessClient($user, $client);
    }

    public function delete(User $user, Client $client): bool
    {
        if (! $user->can('clients.delete')) {
            return false;
        }

        return TenantResourceAccess::userMayAccessClient($user, $client);
    }

    public function restore(User $user, Client $client): bool
    {
        if (! $user->can('clients.delete')) {
            return false;
        }

        return TenantResourceAccess::userMayAccessClient($user, $client);
    }

    public function forceDelete(User $user, Client $client): bool
    {
        if (! $user->can('clients.delete')) {
            return false;
        }

        return TenantResourceAccess::userMayAccessClient($user, $client);
    }

    /** رفع مستندات للأرشيف: من يستطيع عرض العميل أو تعديله */
    public function uploadDocuments(User $user, Client $client): bool
    {
        if (! ($user->can('clients.view') || $user->can('clients.edit'))) {
            return false;
        }

        return TenantResourceAccess::userMayAccessClient($user, $client);
    }
}
