<?php

use App\Jobs\RebuildDashboardDailyMetricsJob;
use App\Jobs\RebuildDashboardFinancialRollupsJob;
use App\Jobs\WarmTenantDashboardSnapshotsJob;
use App\Models\User;
use App\Support\Platform\Tenancy;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('dashboard:rebuild-daily-metrics {--tenant= : Limit rebuild to one tenant id}', function () {
    $opt = $this->option('tenant');
    $tid = ($opt !== null && $opt !== '') ? (int) $opt : null;
    RebuildDashboardDailyMetricsJob::dispatch($tid);
    $this->info('RebuildDashboardDailyMetricsJob dispatched.');
})->purpose('Rebuild dashboard_daily_metrics for the configured history window');

Artisan::command('dashboard:warm-snapshots {--tenant= : Limit warm to one tenant id}', function () {
    $opt = $this->option('tenant');
    if ($opt !== null && $opt !== '') {
        WarmTenantDashboardSnapshotsJob::dispatch((int) $opt);
        $this->info('WarmTenantDashboardSnapshotsJob dispatched for tenant '.(int) $opt);

        return;
    }
    $ids = User::query()->whereNotNull('tenant_id')->distinct()->pluck('tenant_id')->filter(fn ($id) => (int) $id > 0);
    foreach ($ids as $tid) {
        WarmTenantDashboardSnapshotsJob::dispatch((int) $tid);
    }
    $this->info('WarmTenantDashboardSnapshotsJob dispatched for '.$ids->count().' tenants.');
})->purpose('Queue DB dashboard snapshot rebuild (default date range) per tenant');

// أدوات على مستوى السيرفر (سجل الأخطاء المشترك، كاش الإعدادات): للنسخة الأصلية فقط
$insideTenant = static fn (): bool => Tenancy::current() !== null;

// Dashboard: materialized daily invoice/payment rollups (reduces chart query load)
Schedule::job(new RebuildDashboardFinancialRollupsJob)->everyTenMinutes()->withoutOverlapping(8);

// Dashboard: unified daily metrics (tasks + invoice/payment time series)
Schedule::job(new RebuildDashboardDailyMetricsJob)->everyTenMinutes()->withoutOverlapping(8);

// Dashboard: reconcile sharded work counters (corrects drift from incremental deltas)
Schedule::command('dashboard:reconcile-work-counters')->hourly()->withoutOverlapping(20);

// Dashboard: warm DB snapshots for tenants (queue; limits users per tenant via config)
Schedule::command('dashboard:warm-snapshots')->hourly()->withoutOverlapping(30)->runInBackground();

// Global AI ERP Brain — run health, audit, accounting, and data integrity checks every 15 minutes
Schedule::command('ai-erp-brain:run --dashboard')->skip($insideTenant)->everyFifteenMinutes()->withoutOverlapping(5)->runInBackground();

// Extended ERP Brain cycle (health snapshots, audit runs, testing engine) — daily
Schedule::command('erp-brain:run')->skip($insideTenant)->daily()->at('02:00')->withoutOverlapping(60);

// Autonomous System — lightweight monitoring every 15 minutes
Schedule::command('autonomous-system:run --monitor-only')->skip($insideTenant)->everyFifteenMinutes()->withoutOverlapping(10)->runInBackground();

// Autonomous System — full cycle (detect, repair, optimize, insights) daily at 3:00
Schedule::command('autonomous-system:run')->skip($insideTenant)->daily()->at('03:00')->withoutOverlapping(60);

// Production readiness: daily backup (database, config, media)
Schedule::command(Tenancy::current() ? 'backup:run --db' : 'backup:run --all')->daily()->at('01:00')->withoutOverlapping(120);

// Observability: security scan (failed login spikes) every 15 minutes
Schedule::command('observability:security-scan')->everyFifteenMinutes()->withoutOverlapping(5);

// Rule-based self-healing (opt-in; safe defaults — alerts only unless SELF_HEALING_ACTION_* enabled)
Schedule::command('self-healing:run')->skip($insideTenant)
    ->everyFiveMinutes()
    ->when(fn () => (bool) config('self_healing.enabled', false))
    ->withoutOverlapping(4)
    ->runInBackground();

// External-style health probe (opt-in; use OBSERVABILITY_HEALTH_WATCH_URL for public URL on production)
Schedule::command('system:health-watch')->skip($insideTenant)
    ->everyMinute()
    ->when(fn () => (bool) config('observability.health_watch_enabled', false))
    ->withoutOverlapping(50)
    ->runInBackground();

// RBAC: registry → permissions table + superadmin (hourly safety net alongside request debounced sync)
Schedule::command('permissions:sync')->hourly()->withoutOverlapping(10);

// Notifications: overdue invoices reminder (daily at 9:00)
Schedule::command('notifications:overdue-invoices')->daily()->at('09:00')->withoutOverlapping(15);

// Notifications: task deadlines approaching + overdue (daily at 8:00)
Schedule::command('notifications:task-deadlines')->daily()->at('08:00')->withoutOverlapping(15);

// Work: project file renewal / review date (daily at 8:05)
Schedule::command('projects:notify-renewals')->daily()->at('08:05')->withoutOverlapping(10);

// Client documents: renewal reminders (config document_renewals.remind_days_before + due date)
Schedule::command('notifications:client-document-renewals')->daily()->at('08:15')->withoutOverlapping(10);

// Client files: renewal reminders (daily at 08:20)
Schedule::command('notifications:client-file-renewals')->daily()->at('08:20')->withoutOverlapping(10);

// Calendar: remind users before native calendar events (deduped in command)
Schedule::command('calendar:send-reminders')->everyFiveMinutes()->withoutOverlapping(3)->runInBackground();

// Calendar: one-time "event ended" ping for organizer/attendees (deduped)
Schedule::command('calendar:notify-missed')->everySixHours()->withoutOverlapping(20)->runInBackground();

// Platform: run this same schedule inside every open tenant
if (Tenancy::enabled() && Tenancy::current() === null) {
    Schedule::command('tenants:schedule')->everyMinute()->withoutOverlapping(10)->runInBackground();
}
