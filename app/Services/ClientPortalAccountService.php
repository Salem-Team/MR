<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * إنشاء مستخدم ويب لعميل (دور client + صلاحيات الدور من RBAC — قابلة للتعديل لاحقاً من شاشة الأدوار/المستخدم).
 */
class ClientPortalAccountService
{
    public function provision(Client $client, string $plainPassword, ?int $assignedByUserId = null, bool $mustChangePassword = true): User
    {
        $login = $client->portalLogin();

        $role = Role::where('slug', 'client')->where('is_active', true)->first()
            ?? Role::where('slug', 'client')->first();
        if ($role === null) {
            throw ValidationException::withMessages([
                'create_portal_account' => ['دور «عميل» غير مُعرّف في النظام. شغّل السيدر أو permissions:sync.'],
            ]);
        }

        $user = User::createTrusted([
            'name' => $client->name,
            'first_name' => $client->name,
            'last_name' => $client->company ? (string) $client->company : null,
            'email' => $login,
            'portal_client_id' => $client->id,
            'password' => Hash::make($plainPassword),
            'portal_password_recoverable' => $plainPassword,
            'must_change_password' => $mustChangePassword,
            'role' => 'client',
            'tenant_id' => $client->tenant_id,
            'phone' => $client->phone,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $user->syncRoles([$role->id], $assignedByUserId ?? auth()->id());
        if (! $user->hasPermission('dashboard.view')) {
            $user->ensureDirectPermission('dashboard.view');
        }

        return $user;
    }
}
