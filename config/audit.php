<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Async audit persistence
    |--------------------------------------------------------------------------
    | When true, AuditService::log dispatches PersistAuditLogJob instead of
    | INSERT on the request thread. Use QUEUE_CONNECTION=redis in production.
    | Keep false in tests (phpunit.xml) or when you require immediate DB rows.
    */
    'async' => filter_var(env('AUDIT_LOG_ASYNC', false), FILTER_VALIDATE_BOOL),

    /*
    |--------------------------------------------------------------------------
    | Queue name for audit jobs
    |--------------------------------------------------------------------------
    */
    'queue' => env('AUDIT_LOG_QUEUE', 'default'),

    /*
    |--------------------------------------------------------------------------
    | تسجيل طلبات الويب المُحدِثة للحالة (يظهر في /system-log → سجل المراجعة)
    |--------------------------------------------------------------------------
    | يُسجّل POST/PUT/PATCH/DELETE للمستخدم المسجّل مع استثناءات لتفادي التكرار
    | مع سجلات مخصّصة (قيود، فترات، أدوار، صلاحيات…) والمسارات عالية التكرار.
    */
    'http_activity' => [
        'enabled' => filter_var(env('AUDIT_HTTP_ACTIVITY_ENABLED', true), FILTER_VALIDATE_BOOL),
        'skip_route_names' => [
            'login',
            'logout',
        ],
        /** بادئة اسم المسار (مثل roles.) — لا تُسجَّل هنا لأن AuditService يغطيها */
        'skip_route_name_prefixes' => [
            'roles.',
            'permissions.',
            'user-access.',
        ],
        /** أي مسار يحتوي أحد هذه السلاسل يُتخطّى */
        'skip_path_substrings' => [
            '_ignition',
            'telescope',
            'livewire',
            'broadcasting/auth',
            'sanctum',
        ],
    ],

];
