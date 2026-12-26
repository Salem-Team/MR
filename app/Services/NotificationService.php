<?php

namespace App\Services;

use App\Enums\NotificationEvent;
use App\Enums\NotificationPriority;
use App\Jobs\NotifyUsersWithPermissionJob;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Central service to send system notifications for real events.
 * Use from controllers/listeners to keep notifications data-driven.
 * Supports priority (low, normal, high, critical), icon, and event-based dispatch.
 */
class NotificationService
{
    /**
     * Get users that have the given permission (for system-wide notifications).
     * Includes superadmins and any user whose role grants the permission.
     */
    public static function usersWithPermission(string $permissionSlug): Collection
    {
        return User::query()
            ->select([
                'users.id',
                'users.email',
                'users.role',
                'users.notification_preferences',
            ])
            ->where(function ($q) use ($permissionSlug) {
                $q->whereRaw('LOWER(COALESCE(role, ?)) = ?', ['', 'superadmin'])
                    ->orWhereHas('roles', function ($r) {
                        $r->where('slug', 'superadmin');
                    })
                    ->orWhereHas('roles', function ($r) use ($permissionSlug) {
                        $r->whereHas('permissions', function ($p) use ($permissionSlug) {
                            $p->where('slug', $permissionSlug);
                        });
                    });
            })
            ->get();
    }

    /**
     * Notify all users who have the given permission (system-level notification).
     * By default dispatches {@see NotifyUsersWithPermissionJob} so the HTTP request does not
     * query all recipients inline (use Redis queue in production for true non-blocking).
     *
     * @param  int|null  $excludeUserId  Optional user ID to exclude (e.g. the actor)
     */
    public static function notifyUsersWithPermission(
        string $permissionSlug,
        string $type,
        string $title,
        string $message,
        ?string $actionUrl = null,
        ?string $actionLabel = null,
        ?array $meta = null,
        ?int $excludeUserId = null,
        string $priority = NotificationPriority::NORMAL->value,
        ?string $icon = null,
    ): void {
        if (config('notifications.permission_fanout_use_queue', true)) {
            NotifyUsersWithPermissionJob::dispatch(
                $permissionSlug,
                $type,
                $title,
                $message,
                $actionUrl,
                $actionLabel,
                $meta,
                $excludeUserId,
                $priority,
                $icon,
            );

            return;
        }

        self::notifyUsersWithPermissionSynchronously(
            $permissionSlug,
            $type,
            $title,
            $message,
            $actionUrl,
            $actionLabel,
            $meta,
            $excludeUserId,
            $priority,
            $icon,
        );
    }

    /**
     * Fan-out in-process (used by the queue worker). Do not call from hot HTTP paths.
     */
    public static function notifyUsersWithPermissionSynchronously(
        string $permissionSlug,
        string $type,
        string $title,
        string $message,
        ?string $actionUrl = null,
        ?string $actionLabel = null,
        ?array $meta = null,
        ?int $excludeUserId = null,
        string $priority = NotificationPriority::NORMAL->value,
        ?string $icon = null,
    ): void {
        $users = self::usersWithPermission($permissionSlug);
        foreach ($users as $user) {
            if ($excludeUserId !== null && (int) $user->id === (int) $excludeUserId) {
                continue;
            }
            self::notify($user, $type, $title, $message, $actionUrl, $actionLabel, $meta, $priority, $icon);
        }
    }

    /**
     * Queue notification to all users with the given permission (non-blocking).
     * Equivalent to {@see notifyUsersWithPermission} when permission_fanout_use_queue is true.
     */
    public static function notifyUsersWithPermissionAsync(
        string $permissionSlug,
        string $type,
        string $title,
        string $message,
        ?string $actionUrl = null,
        ?string $actionLabel = null,
        ?array $meta = null,
        ?int $excludeUserId = null,
        string $priority = NotificationPriority::NORMAL->value,
        ?string $icon = null,
    ): void {
        NotifyUsersWithPermissionJob::dispatch(
            $permissionSlug,
            $type,
            $title,
            $message,
            $actionUrl,
            $actionLabel,
            $meta,
            $excludeUserId,
            $priority,
            $icon,
        );
    }

    /**
     * Notify a user (database notification). Priority: low, normal, high, critical.
     */
    public static function notify(
        User $user,
        string $type,
        string $title,
        string $message,
        ?string $actionUrl = null,
        ?string $actionLabel = null,
        ?array $meta = null,
        string $priority = NotificationPriority::NORMAL->value,
        ?string $icon = null,
        bool $now = false,
    ): void {
        if ($meta !== null && ! $user->acceptsInAppNotification($meta)) {
            return;
        }

        try {
            $notification = new SystemNotification(
                type: $type,
                title: $title,
                message: $message,
                actionUrl: $actionUrl,
                actionLabel: $actionLabel,
                meta: $meta,
                priority: $priority,
                icon: $icon,
            );
            // $now: تسليم فوري بلا طابور (الإنتاج بلا عامل طابور)
            $now ? $user->notifyNow($notification) : $user->notify($notification);
            \App\Http\Middleware\HandleInertiaRequests::forgetNotificationsCache($user->id);
        } catch (\Throwable $e) {
            Log::warning('NotificationService::notify failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Dispatch a notification by event (uses event default type/priority; pass custom title/message or use template).
     */
    public static function dispatchEvent(
        User $user,
        NotificationEvent $event,
        string $title,
        string $message,
        ?string $actionUrl = null,
        ?string $actionLabel = null,
        ?array $meta = null,
    ): void {
        $priority = $event->defaultPriority();
        $type = $event->defaultType();
        self::notify($user, $type, $title, $message, $actionUrl, $actionLabel, $meta, $priority, null);
    }

    /**
     * Notify multiple users.
     */
    public static function notifyMany(
        iterable $users,
        string $type,
        string $title,
        string $message,
        ?string $actionUrl = null,
        ?string $actionLabel = null,
        ?array $meta = null,
        string $priority = NotificationPriority::NORMAL->value,
        ?string $icon = null,
    ): void {
        foreach ($users as $user) {
            if ($user instanceof User) {
                self::notify($user, $type, $title, $message, $actionUrl, $actionLabel, $meta, $priority, $icon);
            }
        }
    }

    public static function success(User $user, string $title, string $message, ?string $actionUrl = null, ?string $actionLabel = null, string $priority = NotificationPriority::NORMAL->value): void
    {
        self::notify($user, 'success', $title, $message, $actionUrl, $actionLabel, null, $priority);
    }

    public static function info(User $user, string $title, string $message, ?string $actionUrl = null, ?string $actionLabel = null, string $priority = NotificationPriority::NORMAL->value): void
    {
        self::notify($user, 'info', $title, $message, $actionUrl, $actionLabel, null, $priority);
    }

    public static function warning(User $user, string $title, string $message, ?string $actionUrl = null, ?string $actionLabel = null, string $priority = NotificationPriority::NORMAL->value): void
    {
        self::notify($user, 'warning', $title, $message, $actionUrl, $actionLabel, null, $priority);
    }

    public static function error(User $user, string $title, string $message, ?string $actionUrl = null, ?string $actionLabel = null, string $priority = NotificationPriority::HIGH->value, ?array $meta = null): void
    {
        self::notify($user, 'error', $title, $message, $actionUrl, $actionLabel, $meta, $priority);
    }

    public static function activity(User $user, string $title, string $message, ?string $actionUrl = null, ?string $actionLabel = null, ?array $meta = null, string $priority = NotificationPriority::NORMAL->value): void
    {
        self::notify($user, 'activity', $title, $message, $actionUrl, $actionLabel, $meta, $priority);
    }

    /** System/security types with critical priority by default. */
    public static function system(User $user, string $title, string $message, ?string $actionUrl = null, ?string $actionLabel = null, string $priority = NotificationPriority::HIGH->value): void
    {
        self::notify($user, 'system', $title, $message, $actionUrl, $actionLabel, null, $priority, 'tabler-device-desktop');
    }

    public static function security(User $user, string $title, string $message, ?string $actionUrl = null, ?string $actionLabel = null, string $priority = NotificationPriority::CRITICAL->value): void
    {
        self::notify($user, 'security', $title, $message, $actionUrl, $actionLabel, null, $priority, 'tabler-shield-exclamation');
    }

    /**
     * High-impact org events for users who can review audit logs (admins), excluding the actor when set.
     */
    public static function notifyAuditorsImportantActivity(
        string $title,
        string $message,
        ?string $actionUrl = null,
        ?string $actionLabel = null,
        ?int $excludeUserId = null,
    ): void {
        if (! config('notifications.important_activity_enabled', true)) {
            return;
        }
        $permission = (string) config('notifications.important_activity_permission', 'audit_logs.view');
        self::notifyUsersWithPermission(
            $permission,
            'warning',
            $title,
            $message,
            $actionUrl,
            $actionLabel ?? 'عرض',
            null,
            $excludeUserId,
            NotificationPriority::HIGH->value,
            'tabler-alert-triangle',
        );
    }
}
