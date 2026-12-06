<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Permission-based fan-out (notifyUsersWithPermission)
    |--------------------------------------------------------------------------
    | When true, fan-out is dispatched to NotifyUsersWithPermissionJob so the HTTP
    | request does not load all matching users and send notifications inline.
    | With QUEUE_CONNECTION=redis this is non-blocking; with "sync" the job still
    | runs before the response returns (no worse than legacy inline fan-out).
    */
    'permission_fanout_use_queue' => filter_var(
        env('NOTIFICATIONS_PERMISSION_FANOUT_USE_QUEUE', true),
        FILTER_VALIDATE_BOOL
    ),

    /*
    |--------------------------------------------------------------------------
    | Important activity → in-app notifications for auditors
    |--------------------------------------------------------------------------
    | Events like invoice delete, role change, employee delete fan-out to users
    | who have this permission (typically admin / audit_logs.view).
    */
    'important_activity_enabled' => filter_var(
        env('NOTIFICATIONS_IMPORTANT_ACTIVITY_ENABLED', true),
        FILTER_VALIDATE_BOOL
    ),

    'important_activity_permission' => env('NOTIFICATIONS_IMPORTANT_ACTIVITY_PERMISSION', 'audit_logs.view'),

];
