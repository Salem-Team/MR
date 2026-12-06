<?php

/**
 * Phase 8: OPcache preload — load core autoloader and prebuild hot responses.
 * Enable in php.ini: opcache.preload=/var/www/dar-elkhebra/preload.php
 * opcache.preload_user=www-data
 * Restart PHP-FPM after deploy so preload runs.
 */
if (file_exists(__DIR__.'/vendor/autoload.php')) {
    require_once __DIR__.'/vendor/autoload.php';
}

// Optional static /api/health (skips DB probes). Enable only with HEALTH_PRELOAD_STATIC=true in .env + HealthController.
$GLOBALS['health_response'] = [
    'status' => 'ok',
    'timestamp' => date('c'),
];
