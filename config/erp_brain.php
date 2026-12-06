<?php

return [
    'enabled' => env('ERP_BRAIN_ENABLED', true),
    'large_expense_threshold' => (float) env('ERP_BRAIN_LARGE_EXPENSE_THRESHOLD', 50000),
    'alert_permission' => 'settings.ai_brain.view',
    'dashboard_route' => 'erp-brain.dashboard',
];
