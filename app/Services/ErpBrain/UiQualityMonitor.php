<?php

namespace App\Services\ErpBrain;

use Illuminate\Support\Facades\File;

/**
 * Phase 8 — UI/UX Quality Control.
 * Verifies key Vue pages and layout exist; design consistency is enforced by build.
 */
class UiQualityMonitor
{
    public function run(): array
    {
        $checks = [
            'main_layout' => File::exists(resource_path('js/layouts/default.vue')) || File::exists(resource_path('js/Pages/App.vue')),
            'dashboard_page' => File::exists(resource_path('js/Pages/pages/dashboards/crm.vue')),
            'vite_build' => File::exists(public_path('build/manifest.json')) || File::exists(public_path('hot')),
        ];
        $ok = ! in_array(false, $checks);

        return [
            'ok' => $ok,
            'checks' => $checks,
        ];
    }
}
