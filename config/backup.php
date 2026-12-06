<?php

return [
    'path' => env('BACKUP_PATH', storage_path('app/backups')),
    'retain_days' => (int) env('BACKUP_RETAIN_DAYS', 14),
];
