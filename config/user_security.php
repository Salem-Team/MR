<?php

return [

    /*
    |--------------------------------------------------------------------------
    | IP geolocation (تقريبي)
    |--------------------------------------------------------------------------
    | يُستخدم لعرض المدينة/الدولة للمستخدم. يُخزَّن الناتج في الكاش لتقليل الطلبات الخارجية.
    | عطّل في البيئات التي لا تسمح بالاتصال الخارجي.
    */
    /*
     * Off by default: external HTTP on every new IP blocks PHP-FPM workers under concurrent logins.
     * Enable only when ipapi.co (or future provider) is reachable and you use Redis for cache.
     */
    'geo_lookup_enabled' => env('USER_SECURITY_GEO_LOOKUP', false),

    'geo_cache_ttl_seconds' => (int) env('USER_SECURITY_GEO_CACHE_TTL', 86_400),

    /*
    |--------------------------------------------------------------------------
    | عرض السجل في واجهة «نشاط الأمان»
    |--------------------------------------------------------------------------
    */
    'activity_page_limit' => (int) env('USER_SECURITY_ACTIVITY_LIMIT', 80),

];
