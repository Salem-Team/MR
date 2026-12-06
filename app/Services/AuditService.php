<?php

namespace App\Services;

use App\Jobs\PersistAuditLogJob;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Request;

/**
 * Central audit logging for sensitive actions (auth, RBAC, financial).
 * Logs are immutable (append-only).
 */
class AuditService
{
    public static function log(
        string $subject,
        int $subjectId,
        string $action,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $description = null,
        ?int $userId = null
    ): ?AuditLog {
        $resolvedUserId = $userId ?? auth()->id();

        $attributes = [
            'model_type' => $subject,
            'model_id' => $subjectId,
            'action' => $action,
            'user_id' => $resolvedUserId,
            // لقطة الاسم وقت الحدث — FK المستخدم ON DELETE SET NULL فحذف الحساب يمحو user_id من السجل
            'user_name' => self::resolveActorName($resolvedUserId),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'description' => $description,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
        ];

        if (config('audit.async', false)) {
            try {
                PersistAuditLogJob::dispatch($attributes)->onQueue((string) config('audit.queue', 'default'));

                return null;
            } catch (\Throwable $e) {
                report($e);

                return null;
            }
        }

        try {
            return AuditLog::create($attributes);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private static function resolveActorName(?int $userId): ?string
    {
        if ($userId === null) {
            return null;
        }

        try {
            $authUser = auth()->user();
            if ($authUser && (int) $authUser->getKey() === $userId) {
                return $authUser->name;
            }

            return User::query()->whereKey($userId)->value('name');
        } catch (\Throwable) {
            return null;
        }
    }

    public static function logLogin(User $user, bool $success = true): void
    {
        self::log(
            'auth',
            0,
            $success ? 'login' : 'login_failed',
            null,
            ['email' => $user->email, 'user_id' => $user->id],
            $success ? 'تسجيل دخول ناجح' : 'فشل تسجيل الدخول',
            $user->id
        );
    }

    /**
     * تسجيل محاولة تسجيل دخول فاشلة (لا يوجد user — للاستخدام من حدث Failed).
     */
    public static function logFailedLoginAttempt(?string $email = null): void
    {
        self::log(
            'auth',
            0,
            'login_failed',
            null,
            ['email' => $email],
            'فشل تسجيل الدخول',
            null
        );
    }

    public static function logLogout(User $user): void
    {
        self::log(
            'auth',
            0,
            'logout',
            null,
            ['user_id' => $user->id],
            'تسجيل خروج',
            $user->id
        );
    }

    public static function logRoleAssigned(User $targetUser, int $roleId, string $roleName): void
    {
        self::log(
            'user',
            $targetUser->id,
            'role_assigned',
            null,
            ['role_id' => $roleId, 'role_name' => $roleName],
            'تعيين الدور «'.$roleName.'» للمستخدم #'.$targetUser->id
        );
    }

    public static function logRoleRemoved(User $targetUser, int $roleId, string $roleName): void
    {
        self::log(
            'user',
            $targetUser->id,
            'role_removed',
            null,
            ['role_id' => $roleId, 'role_name' => $roleName],
            'إزالة الدور «'.$roleName.'» من المستخدم #'.$targetUser->id
        );
    }

    public static function logRoleCreated(int $roleId, array $data): void
    {
        self::log('role', $roleId, 'created', null, $data, 'إنشاء دور جديد');
    }

    public static function logRoleUpdated(int $roleId, ?array $old, array $new): void
    {
        self::log('role', $roleId, 'updated', $old, $new, 'تحديث الدور');
    }

    public static function logRoleDeleted(int $roleId, string $roleName): void
    {
        self::log('role', $roleId, 'deleted', ['name' => $roleName], null, 'حذف الدور');
    }

    public static function logPermissionCreated(int $permissionId, array $data): void
    {
        self::log('permission', $permissionId, 'created', null, $data, 'إنشاء صلاحية جديدة');
    }

    public static function logPermissionUpdated(int $permissionId, ?array $old, array $new): void
    {
        self::log('permission', $permissionId, 'updated', $old, $new, 'تحديث الصلاحية');
    }

    public static function logPermissionDeleted(int $permissionId, string $slug): void
    {
        self::log('permission', $permissionId, 'deleted', ['slug' => $slug], null, 'حذف الصلاحية');
    }

    /** Log role-permission attach/detach (matrix toggle). */
    public static function logRolePermissionToggled(int $roleId, int $permissionId, bool $granted, string $roleName, string $permissionSlug): void
    {
        self::log(
            'role_permission',
            $roleId,
            $granted ? 'permission_granted' : 'permission_revoked',
            ['permission_id' => $permissionId, 'slug' => $permissionSlug],
            ['granted' => $granted, 'role_name' => $roleName],
            $granted ? ('منح صلاحية «'.$permissionSlug.'» للدور «'.$roleName.'»') : ('إزالة صلاحية «'.$permissionSlug.'» من الدور «'.$roleName.'»')
        );
    }

    /** Log user permission overrides updated (employee-level grants/revokes). */
    public static function logUserPermissionOverridesUpdated(int $userId, string $userName, ?array $oldOverrides, array $newOverrides): void
    {
        self::log(
            'user',
            $userId,
            'permission_overrides_updated',
            ['overrides' => $oldOverrides],
            ['overrides' => $newOverrides],
            'تحديث صلاحيات المستخدم «'.$userName.'» (صلاحيات مخصصة)'
        );
    }
}
