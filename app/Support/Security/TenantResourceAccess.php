<?php

declare(strict_types=1);

namespace App\Support\Security;

use App\Models\Client;
use App\Models\User;

/**
 * Object-level tenant checks for shared-DB multi-tenancy.
 *
 * Complements {@see \App\Models\Concerns\BelongsToTenant} global scope (which is skipped when
 * the authenticated user has no tenant_id — a case this class still restricts).
 */
final class TenantResourceAccess
{
    /**
     * Whether the user may access this client row (read/update/delete) beyond permission slugs.
     *
     * Rules:
     * - Both user and client have non-null tenant_id: must match.
     * - Both null: allowed (legacy single-org rows).
     * - User has tenant, client null: allowed only if legacy shared-null is enabled (finance pickers).
     * - User null, client non-null: denied (cannot access another org's rows without a tenant context).
     */
    public static function userMayAccessClient(User $user, Client $client): bool
    {
        if (! $client->isVisibleTo($user)) {
            return false;
        }

        if ($user->isBranchManager()) {
            $ub = $user->branch_id;
            $cb = $client->branch_id ?? null;
            if ($ub === null || $cb === null) {
                return false;
            }

            if ((int) $ub !== (int) $cb) {
                return false;
            }
        }

        if ($user->shouldLimitClientsToWorkAssignments()) {
            if (! $client->isAccessibleToEmployeeViaProjects($user)) {
                return false;
            }
        }

        $uid = $user->tenant_id;
        $cid = $client->tenant_id;

        if ($uid !== null && $cid !== null) {
            return (int) $uid === (int) $cid;
        }

        if ($uid === null && $cid === null) {
            return true;
        }

        if ($uid !== null && $cid === null) {
            return (bool) config('tenant.legacy_null_client_visible_to_tenant_users', true);
        }

        // User without tenant_id but client belongs to a tenant — do not allow cross-org peek.
        return false;
    }
}
