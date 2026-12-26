<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;
use App\Services\ClientService;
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
        return $user->can('clients.view') || $user->can('leads.view');
    }

    public function view(User $user, Client $client): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return TenantResourceAccess::userMayAccessClient($user, $client) && $this->mayOpenPotential($user, $client);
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

        return TenantResourceAccess::userMayAccessClient($user, $client) && $this->mayOpenPotential($user, $client) && ! $client->isReadOnlyFor($user);
    }

    public function delete(User $user, Client $client): bool
    {
        if (! $user->can('clients.delete')) {
            return false;
        }

        return TenantResourceAccess::userMayAccessClient($user, $client) && $this->mayOpenPotential($user, $client) && ! $client->isReadOnlyFor($user);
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
        if (! ($this->viewAny($user) || $user->can('clients.edit'))) {
            return false;
        }

        return TenantResourceAccess::userMayAccessClient($user, $client) && $this->mayOpenPotential($user, $client) && ! $client->isReadOnlyFor($user);
    }

    /** «عميل محتمل» يحتاج صلاحيته حتى بالرابط المباشر؛ صاحب المرحلة المفتوحة وحساب البوابة (سجله) مستثنيان. */
    private function mayOpenPotential(User $user, Client $client): bool
    {
        if ($user->isSuperAdminOrAdmin() || $user->isPortalClient() || $user->can('leads.view')) {
            return true;
        }
        $potential = Client::query()->whereKey($client->id);
        ClientService::whereBeforeVisit($potential, $client->tenant_id);

        return ! $potential->exists() || $client->assignments()->whereNull('completed_at')->heldBy($user)->exists();
    }
}
