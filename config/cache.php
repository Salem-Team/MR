<?php

use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Cache Store
    |--------------------------------------------------------------------------
    |
    | This option controls the default cache store that will be used by the
    | framework. This connection is utilized if another isn't explicitly
    | specified when running a cache operation inside the application.
    |
    */

    'default' => env('CACHE_STORE', env('CACHE_DRIVER', 'file')),

    /*
    |--------------------------------------------------------------------------
    | Cache Stores
    |--------------------------------------------------------------------------
    |
    | Here you may define all of the cache "stores" for your application as
    | well as their drivers. You may even define multiple stores for the
    | same cache driver to group types of items stored in your caches.
    |
    | Supported drivers: "array", "database", "file", "memcached",
    |                    "redis", "dynamodb", "octane",
    |                    "failover", "null"
    |
    */

    'stores' => [

        'array' => [
            'driver' => 'array',
            'serialize' => false,
        ],

        'database' => [
            'driver' => 'database',
            'connection' => env('DB_CACHE_CONNECTION'),
            'table' => env('DB_CACHE_TABLE', 'cache'),
            'lock_connection' => env('DB_CACHE_LOCK_CONNECTION'),
            'lock_table' => env('DB_CACHE_LOCK_TABLE'),
        ],

        'file' => [
            'driver' => 'file',
            'path' => storage_path('framework/cache/data'),
            'lock_path' => storage_path('framework/cache/data'),
        ],

        'memcached' => [
            'driver' => 'memcached',
            'persistent_id' => env('MEMCACHED_PERSISTENT_ID'),
            'sasl' => [
                env('MEMCACHED_USERNAME'),
                env('MEMCACHED_PASSWORD'),
            ],
            'options' => [
                // Memcached::OPT_CONNECT_TIMEOUT => 2000,
            ],
            'servers' => [
                [
                    'host' => env('MEMCACHED_HOST', '127.0.0.1'),
                    'port' => env('MEMCACHED_PORT', 11211),
                    'weight' => 100,
                ],
            ],
        ],

        'redis' => [
            'driver' => 'redis',
            'connection' => env('REDIS_CACHE_CONNECTION', 'cache'),
            'lock_connection' => env('REDIS_CACHE_LOCK_CONNECTION', 'default'),
        ],

        'dynamodb' => [
            'driver' => 'dynamodb',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            'table' => env('DYNAMODB_CACHE_TABLE', 'cache'),
            'endpoint' => env('DYNAMODB_ENDPOINT'),
        ],

        'octane' => [
            'driver' => 'octane',
        ],

        'failover' => [
            'driver' => 'failover',
            'stores' => [
                'database',
                'array',
            ],
        ],

        /* Production: try Redis first, fall back to file if Redis is down (no crash). */
        'redis_file_failover' => [
            'driver' => 'failover',
            'stores' => [
                'redis',
                'file',
            ],
        ],

        /*
        | Short-TTL full dashboard v2 JSON (see DashboardFullSnapshotTieredCache).
        | Uses same Redis host as app cache by default; separate connection optional.
        */
        'dashboard_snapshot' => [
            'driver' => 'redis',
            'connection' => env('DASHBOARD_SNAPSHOT_REDIS_CONNECTION', env('REDIS_CACHE_CONNECTION', 'cache')),
            'lock_connection' => env('REDIS_CACHE_LOCK_CONNECTION', 'default'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Cache Key Prefix
    |--------------------------------------------------------------------------
    |
    | When utilizing the APC, database, memcached, Redis, and DynamoDB cache
    | stores, there might be other applications using the same cache. For
    | that reason, you may prefix every cache key to avoid collisions.
    |
    */

    'prefix' => env('CACHE_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-cache-'),

    /*
    |--------------------------------------------------------------------------
    | Application Cache TTLs (seconds) — أوتو كاش مع إبطال عند التعديل
    |--------------------------------------------------------------------------
    | الكاش يُبطّل تلقائياً عند: تحديث المستخدم (auth + profile)، قراءة الإشعارات.
    | تقليل القيم يظهر التعديلات أسرع إن لم يُحدَّث الفرونت (reload) بعد الحفظ.
    */
    'ttl' => [
        'auth_user' => (int) env('CACHE_TTL_AUTH_USER', 300),
        /** Navbar + Inertia share — يُبطّل فوراً عند إشعار جديد أو قراءة */
        'notifications' => (int) env('CACHE_TTL_NOTIFICATIONS', 90),
        /** GET /notifications?per_page= — كاش قصير؛ الطلبات المتكررة تخدم من الكاش دون ضرب DB */
        'notifications_panel_poll' => (int) env('CACHE_TTL_NOTIFICATIONS_PANEL_POLL', 45),
        'user_profile' => (int) env('CACHE_TTL_USER_PROFILE', 600),
        'dashboard' => (int) env('CACHE_TTL_DASHBOARD', 60),
    ],

];
