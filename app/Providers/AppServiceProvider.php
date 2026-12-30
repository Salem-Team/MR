<?php

namespace App\Providers;

use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\CalendarEvent;
use App\Models\Client;
use App\Models\Contract;
use App\Models\EmployeeShift;
use App\Models\Finance\Estimate;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;
use App\Models\InventoryItem;
use App\Models\KPI;
use App\Models\KPIMeasurement;
use App\Models\Leave;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\RoadmapMilestone;
use App\Models\RoadmapTask;
use App\Models\Task;
use App\Models\TaskSubtask;
use App\Models\User;
use App\Observers\ContractWorkCounterObserver;
use App\Observers\DashboardDailyMetricsFinanceObserver;
use App\Observers\DashboardEventFeedContractObserver;
use App\Observers\DashboardEventFeedInvoiceObserver;
use App\Observers\DashboardEventFeedPaymentObserver;
use App\Observers\DashboardEventFeedProjectObserver;
use App\Observers\DashboardEventFeedTaskObserver;
use App\Observers\Finance\FiscalPeriodObserver;
use App\Observers\Finance\JournalEntryObserver;
use App\Observers\InventoryItemObserver;
use App\Observers\ProjectWorkCounterObserver;
use App\Observers\TaskObserver;
use App\Observers\TaskSubtaskObserver;
use App\Services\Calendar\CalendarBroadcastService;
use App\Services\Kpi\KpiDashboardCacheService;
use App\Services\RbacRegistryAutoSyncService;
use App\Support\CacheKeyRegistry;
use App\Support\WebPush\WebPushVapidBootstrap;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\LoginResponse as FortifyLoginResponseContract;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as FortifyTwoFactorLoginResponseContract;
use Symfony\Component\Mime\Address;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        \Illuminate\Database\Connection::resolverFor('pgsql', fn (...$args) => new class(...$args) extends \Illuminate\Database\PostgresConnection
        {
            protected function getDefaultQueryGrammar()
            {
                return new \App\Support\CaseInsensitivePostgresGrammar($this);
            }
        });

        $this->app->singleton(FortifyLoginResponseContract::class, \App\Http\Responses\Fortify\LoginResponse::class);
        $this->app->singleton(FortifyTwoFactorLoginResponseContract::class, \App\Http\Responses\Fortify\TwoFactorLoginResponse::class);

        $this->app->bind(\App\Contracts\StockAvailability::class, \App\Services\InventoryStockAvailability::class);

        // Register Finance Services
        $this->app->singleton(\App\Services\Finance\JournalEntryService::class);
        $this->app->singleton(\App\Services\Finance\AutoEntryService::class);
        $this->app->singleton(\App\Services\Finance\AccountBalanceService::class);
        $this->app->singleton(\App\Services\Finance\ReportService::class);

        // Resilience: circuit breaker (file-based, no DB/Redis dependency)
        $this->app->singleton(\App\Services\Resilience\DatabaseCircuitBreaker::class, function ($app) {
            $config = config('resilience.db_circuit', []);

            return new \App\Services\Resilience\DatabaseCircuitBreaker(
                $config['failure_threshold'] ?? 5,
                $config['success_threshold'] ?? 2,
                $config['open_seconds'] ?? 30
            );
        });
        // Retry with exponential backoff
        $this->app->singleton(\App\Services\Resilience\RetryService::class, function ($app) {
            $config = config('resilience.retry', []);

            return new \App\Services\Resilience\RetryService(
                $config['max_attempts'] ?? 3,
                $config['base_delay_ms'] ?? 50,
                $config['max_delay_ms'] ?? 250
            );
        });
        $this->app->singleton(\App\Services\Resilience\ResilientLogger::class);
        $this->app->singleton(\App\Services\Resilience\LoadAwareness::class);
        $this->app->singleton(\App\Services\Branding\BrandingService::class);
    }

    /**
     * Bootstrap any application services.
     * Order matters: fail-safe Redis fallback first so cache/session/queue never crash the app.
     */
    public function boot(): void
    {
        \App\Services\Finance\PostingPeriodGuard::register();
        \App\Services\Finance\VoucherService::register();

        Event::listen(RequestReceived::class, function (): void {
            $this->registerDynamicBrandingTranslations();
        });
        Event::listen(JobProcessing::class, function (): void {
            app(\App\Services\Branding\BrandingService::class)->bustCache();
            $this->registerDynamicBrandingTranslations();
        });

        Event::listen(MessageSending::class, static function (MessageSending $event): void {
            try {
                $from = $event->message->getFrom();
                if ($from !== []) {
                    $from[0] = new Address($from[0]->getAddress(), branding()->displayName());
                    $event->message->from(...$from);
                }
            } catch (\Throwable) {
                // Preserve Laravel's neutral configured sender if branding is unavailable.
            }
        });

        // Web Push: دمج مفاتيح VAPID من التخزين قبل أي كود يقرأ config('webpush.*')
        WebPushVapidBootstrap::mergeStorageKeysIfEnvEmpty();

        RedirectIfAuthenticated::redirectUsing(function (Request $request): string {
            $user = $request->user();
            if ($user instanceof User) {
                return $user->defaultHomePath();
            }

            return '/dashboard';
        });

        $this->ensureProductionDebugOff();
        $this->ensureRedisFallbackSafe();
        $this->ensureDatabaseDriverAvailable();
        $this->alignWebPushDatabaseWithDefault();
        $this->ensureDatabaseConfigValid();
        $this->ensureCacheWorksAuto();
        $this->ensureFileCacheDataDirectory();
        $this->ensureStorageWritableRuntime();

        // Blade directive to reshape Arabic text for PDF exports (prevents disconnected letters)
        Blade::directive('arabic', function (string $expression) {
            return "<?php echo \App\Support\Pdf\PdfExportHelper::reshapeText($expression); ?>";
        });

        /** عربي مُشكَّل لـ DomPDF (يُستخدم مع generatePdf(..., reshapeNestedStrings: false)) */
        Blade::directive('arabicDompdf', function (string $expression) {
            // passthrough: التشكيل العربي مركزي الآن في PdfExportHelper::shapeHtmlForDompdf على HTML النهائي — التشكيل هنا أيضاً = انعكاس مزدوج
            return "<?php echo e($expression); ?>";
        });

        // نفس nonce الـ CSP لوسوم @vite حتى لا تُحظر سكربتات الـ build في وضع الإنتاج الصارم.
        View::composer('app', function (): void {
            if (! function_exists('csp_nonce')) {
                return;
            }
            $nonce = (string) csp_nonce();
            if ($nonce !== '') {
                Vite::useCspNonce($nonce);
            }
        });

        $this->registerDynamicBrandingTranslations();

        Task::observe([TaskObserver::class, DashboardEventFeedTaskObserver::class]);
        Project::observe([ProjectWorkCounterObserver::class, DashboardEventFeedProjectObserver::class]);
        Contract::observe([ContractWorkCounterObserver::class, DashboardEventFeedContractObserver::class]);
        TaskSubtask::observe(TaskSubtaskObserver::class);
        InventoryItem::observe(InventoryItemObserver::class);

        // HR Module Observers
        \App\Models\User::observe(\App\Observers\UserObserver::class);
        \App\Models\Designation::observe(\App\Observers\DesignationObserver::class);
        \App\Models\Role::observe(\App\Observers\RoleObserver::class);

        // Finance Module Observers
        JournalEntry::observe(JournalEntryObserver::class);
        FiscalPeriod::observe(FiscalPeriodObserver::class);
        Invoice::observe([DashboardDailyMetricsFinanceObserver::class, DashboardEventFeedInvoiceObserver::class]);
        Payment::observe([DashboardDailyMetricsFinanceObserver::class, DashboardEventFeedPaymentObserver::class]);

        $this->registerDashboardCacheInvalidation();
        $this->registerCalendarBroadcastInvalidation();
        $this->registerKpiIndexCacheInvalidation();

        $this->registerObservabilitySlowQueryLog();
        $this->registerApiRateLimits();
        $this->registerBroadcastChannels();

        if (! $this->app->runningInConsole()) {
            try {
                RbacRegistryAutoSyncService::maybeSyncFromRegistry();
            } catch (\Throwable) {
                // never block boot
            }
        }

        Request::macro('validateForm', function (array $rules, array $messages = [], array $attributes = []): array {
            /** @var Request $this */
            return $this->validate(
                $rules,
                array_merge(validation_short_messages(), $messages),
                array_merge(validation_attribute_labels(), $attributes)
            );
        });

        $this->registerHrEmployeeRouteBinding();
    }

    /**
     * ربط {employee} في مسارات HR: نفس نطاق قائمة الموظفين + تضمين المحذوفين ناعماً (عرض السجل بعد الحذف الناعم).
     */
    protected function registerHrEmployeeRouteBinding(): void
    {
        Route::bind('employee', function (string $value) {
            if ($value === '' || ! ctype_digit($value)) {
                throw (new ModelNotFoundException)->setModel(User::class, [$value]);
            }
            $user = User::query()
                ->withTrashed()
                ->whereKey((int) $value)
                ->whereHrEmployeesRoster()
                ->first();
            if ($user === null) {
                throw (new ModelNotFoundException)->setModel(User::class, [(int) $value]);
            }

            return $user;
        });
    }

    /**
     * Invalidate dashboard cache version when key entities change so polling clients refetch.
     */
    protected function registerDashboardCacheInvalidation(): void
    {
        $bump = function (?object $model = null): void {
            $tenantId = null;
            if ($model !== null && property_exists($model, 'tenant_id') && $model->tenant_id !== null) {
                $tenantId = (int) $model->tenant_id;
            }
            CacheKeyRegistry::bumpDashboardVersion($tenantId);
        };
        foreach ([Task::class, Project::class, Contract::class, Client::class, Invoice::class, Attendance::class, AttendanceLog::class] as $model) {
            if (! class_exists($model)) {
                continue;
            }
            $model::created($bump);
            $model::updated($bump);
        }
    }

    /**
     * KPI list aggregates (counts + measurement histogram) stay fresh after CRUD or measurements.
     */
    /**
     * When integrated modules change, notify calendar Echo subscribers to reload events.
     */
    protected function registerCalendarBroadcastInvalidation(): void
    {
        $b = fn (object $m) => CalendarBroadcastService::invalidateFromModel($m);

        Task::saved(function (Task $t) use ($b) {
            if ($t->wasRecentlyCreated || $t->wasChanged(['due_date', 'start_date', 'status', 'assigned_to', 'project_id', 'name'])) {
                $b($t);
            }
        });
        Task::deleted($b);

        Project::saved(function (Project $p) use ($b) {
            if ($p->wasRecentlyCreated || $p->wasChanged(['start_date', 'end_date', 'status', 'client_id', 'project_manager_id', 'name'])) {
                $b($p);
            }
        });
        Project::deleted($b);

        foreach ([Contract::class, Attendance::class, CalendarEvent::class, Leave::class] as $class) {
            $class::saved($b);
            $class::deleted($b);
        }

        Client::saved(function (Client $c) use ($b) {
            if ($c->wasRecentlyCreated || $c->wasChanged(['follow_up_at', 'name', 'status', 'company', 'email', 'phone'])) {
                $b($c);
            }
        });
        Client::deleted($b);

        Invoice::saved(function (Invoice $inv) use ($b) {
            if ($inv->wasRecentlyCreated || $inv->wasChanged(['due_date', 'status', 'project_id', 'client_id', 'total'])) {
                $b($inv);
            }
        });
        Invoice::deleted($b);

        Payment::saved(function (Payment $pay) use ($b) {
            if ($pay->wasRecentlyCreated || $pay->wasChanged(['payment_date', 'status', 'amount', 'client_id'])) {
                $b($pay);
            }
        });
        Payment::deleted($b);

        Estimate::saved(function (Estimate $est) use ($b) {
            if ($est->wasRecentlyCreated || $est->wasChanged(['expiry_date', 'status', 'client_id', 'total'])) {
                $b($est);
            }
        });
        Estimate::deleted($b);

        foreach ([Roadmap::class, RoadmapMilestone::class, RoadmapTask::class, EmployeeShift::class] as $class) {
            $class::saved($b);
            $class::deleted($b);
        }
    }

    protected function registerKpiIndexCacheInvalidation(): void
    {
        if (! class_exists(KPI::class) || ! class_exists(KPIMeasurement::class)) {
            return;
        }

        KPI::saved(fn (KPI $kpi) => KpiDashboardCacheService::forgetFromKpi($kpi));
        KPI::deleted(fn (KPI $kpi) => KpiDashboardCacheService::forgetFromKpi($kpi));
        KPI::restored(fn (KPI $kpi) => KpiDashboardCacheService::forgetFromKpi($kpi));

        KPIMeasurement::saved(fn (KPIMeasurement $m) => KpiDashboardCacheService::forgetFromMeasurement($m));
        KPIMeasurement::deleted(fn (KPIMeasurement $m) => KpiDashboardCacheService::forgetFromMeasurement($m));
    }

    protected function registerBroadcastChannels(): void
    {
        Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
            return (int) $user->id === (int) $id;
        });
    }

    /**
     * API rate limits (use Redis in production so limits are shared across workers).
     * Throttle key by user id when authenticated, else by IP.
     */
    protected function registerApiRateLimits(): void
    {
        RateLimiter::for('api', function (Request $request) {
            $key = $request->user()
                ? 'api:user:'.$request->user()->id
                : 'api:ip:'.$request->ip();

            return Limit::perMinute((int) config('performance.api_rate_limit_per_minute', 300))->by($key);
        });

        RateLimiter::for('api-strict', function (Request $request) {
            $key = $request->user()
                ? 'api-strict:user:'.$request->user()->id
                : 'api-strict:ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('notifications-poll', function (Request $request) {
            if ($request->user()) {
                return Limit::perMinute((int) config('performance.notifications_poll_per_minute', 90))
                    ->by('notifications-poll:user:'.$request->user()->id);
            }

            return Limit::perMinute(40)->by('notifications-poll:ip:'.$request->ip());
        });

        /** POST /api/internal/sync — per IP; config read at request time (see config/sync.php). */
        RateLimiter::for('internal-sync', function (Request $request) {
            $perMinute = max(1, (int) config('sync.rate_limit_per_minute', 6));

            return Limit::perMinute($perMinute)->by('internal-sync:ip:'.$request->ip());
        });
    }

    protected function registerObservabilitySlowQueryLog(): void
    {
        if (! config('observability.enabled', true)) {
            return;
        }
        $threshold = (int) config('observability.slow_query_threshold_ms', 1000);
        if ($threshold <= 0) {
            return;
        }
        try {
            DB::listen(function ($query) use ($threshold) {
                $ms = $query->time;
                if ($ms >= $threshold) {
                    \Illuminate\Support\Facades\Log::channel('single')->warning('Slow query', [
                        'sql' => $query->sql,
                        'time_ms' => $ms,
                        'bindings' => $query->bindings,
                    ]);
                    if (class_exists(\App\Services\ObservabilityService::class)) {
                        \App\Services\ObservabilityService::evaluateAlert(
                            'slow_query',
                            'warning',
                            'استعلام بطيء',
                            "الوقت: {$ms} ms",
                            ['sql' => \Str::limit($query->sql, 200)]
                        );
                    }
                }
            });
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * Production safeguard: never run with APP_DEBUG=true when APP_ENV=production.
     */
    protected function ensureProductionDebugOff(): void
    {
        if (app()->environment('production') && config('app.debug')) {
            config(['app.debug' => false]);
            try {
                \Illuminate\Support\Facades\Log::channel('single')->warning(
                    'APP_DEBUG was true in production; forced to false for security.'
                );
            } catch (\Throwable $e) {
                // do not crash boot
            }
        }
    }

    /**
     * إذا كان .env مضبوطاً على MySQL وامتداد pdo_mysql غير موجود، نستخدم SQLite تلقائياً.
     * وعند استخدام SQLite نتأكد أن مسار الملف صحيح (ليس اسم قاعدة مثل dar_elkhebra_db).
     */
    protected function ensureDatabaseDriverAvailable(): void
    {
        $connection = config('database.default');

        if ($connection === 'mysql' && ! extension_loaded('pdo_mysql')) {
            config(['database.default' => 'sqlite']);
        }

        if ($connection === 'mariadb' && ! extension_loaded('pdo_mysql')) {
            config(['database.default' => 'sqlite']);
        }

        // محلياً: إن كان MySQL/MariaDB مضبوطاً لكن المنفذ غير مستجيب (خدمة متوقفة)، نستخدم SQLite بدل صفحة 503.
        if (in_array(config('database.default'), ['mysql', 'mariadb'], true)
            && extension_loaded('pdo_mysql')
            && extension_loaded('pdo_sqlite')
            && $this->shouldAutoUseSqliteWhenMysqlTcpUnreachable()
            && ! $this->defaultMysqlLikeTcpReachable()) {
            try {
                \Illuminate\Support\Facades\Log::channel('single')->info(
                    'MySQL/MariaDB unreachable on configured host/port; using SQLite for local APP_ENV. Run `php artisan migrate` if tables are missing. Start the DB service or set DB_AUTO_SQLITE_WHEN_MYSQL_UNREACHABLE=false in .env to require MySQL.',
                    [
                        'driver' => config('database.default'),
                        'host' => $this->mysqlLikeWriteHost(),
                        'port' => config('database.connections.'.config('database.default').'.port'),
                    ]
                );
            } catch (\Throwable) {
            }
            config(['database.default' => 'sqlite']);
            DB::purge();
        }

        if (config('database.default') === 'sqlite') {
            $path = config('database.connections.sqlite.database');
            $isValidPath = $path && (
                str_ends_with(strtolower($path), '.sqlite') ||
                str_contains($path, DIRECTORY_SEPARATOR) ||
                file_exists($path)
            );
            if (! $isValidPath) {
                $path = database_path('database.sqlite');
                config(['database.connections.sqlite.database' => $path]);
            }
            if (! file_exists($path)) {
                @touch($path);
            }
            // حل جذري: مع SQLite لا نخزّن الجلسات في قاعدة البيانات أبداً،
            // حتى لو كان SESSION_DRIVER=database في .env، لتجنب خطأ "database disk image is malformed"
            // عند تلف ملف SQLite (الجلسات تُخزّن في storage/framework/sessions).
            config(['session.driver' => 'file']);

            // إصلاح تلقائي جذري: عند التشغيل من Artisan (لا يوجد سيرفر يمسك الملف)،
            // إذا كانت القاعدة تالفة نعيد إنشاءها تلقائياً مرة واحدة.
            // لا يُنفَّذ في بيئة الاختبار (testing) لتجنب استدعاء أوامر تطلب تأكيداً.
            if (app()->runningInConsole() && $path !== ':memory:' && ! app()->environment('testing')) {
                $this->autoRepairSqliteIfMalformed();
            }
        }

        $this->bootstrapLocalSqliteSchemaIfMissing();
    }

    /**
     * عند التطوير المحلي مع SQLite (غالباً بعد تعطّل MySQL): إن لم تُشغَّل الهجرات يظهر 500 على الصفحات.
     * تشغيل migrate --force مرة واحدة بعد التحقق من غياب جدول المشاريع.
     */
    protected function bootstrapLocalSqliteSchemaIfMissing(): void
    {
        if (! app()->environment('local') || app()->environment('testing')) {
            return;
        }
        if (config('database.default') !== 'sqlite') {
            return;
        }
        if (filter_var(env('DB_AUTO_BOOTSTRAP_SQLITE', true), FILTER_VALIDATE_BOOL) === false) {
            return;
        }

        try {
            if (Schema::hasTable('projects')) {
                return;
            }
        } catch (\Throwable) {
            return;
        }

        $dbPath = (string) config('database.connections.sqlite.database');
        $sentinel = storage_path('framework/sqlite_bootstrap_'.hash('sha256', $dbPath));

        if (is_file($sentinel) && trim((string) @file_get_contents($sentinel)) === 'ok') {
            @unlink($sentinel);
        }

        @file_put_contents($sentinel, 'pending');

        try {
            Log::info('Local SQLite: core tables missing; running migrate --force.', ['database' => $dbPath]);
            Artisan::call('migrate', ['--force' => true]);
        } catch (\Throwable $e) {
            @unlink($sentinel);
            Log::error('Local SQLite auto-migrate failed.', ['error' => $e->getMessage()]);

            return;
        }

        try {
            if (Schema::hasTable('projects')) {
                @file_put_contents($sentinel, 'ok');
            } else {
                @unlink($sentinel);
                Log::warning('Local SQLite auto-migrate finished but projects table is still missing.');
            }
        } catch (\Throwable) {
            @unlink($sentinel);
        }
    }

    /**
     * جدول push_subscriptions (حزمة webpush) يجب أن يستخدم نفس اتصال التطبيق الافتراضي.
     * عند التراجع إلى SQLite لأن MySQL غير متاح، يبقى config('webpush.database_connection') على mysql من الإعداد الأولي —
     * فيُنفَّذ exists() على MySQL ويُعلّق الطلب حتى انتهاء max_execution_time (خطأ 500 على DELETE وغيره).
     */
    protected function alignWebPushDatabaseWithDefault(): void
    {
        $explicit = env('WEBPUSH_DB_CONNECTION');
        if (is_string($explicit) && $explicit !== '') {
            return;
        }
        config(['webpush.database_connection' => config('database.default')]);
    }

    /**
     * Local dev only: avoid hard 503 when MySQL is stopped; requires pdo_sqlite.
     */
    protected function shouldAutoUseSqliteWhenMysqlTcpUnreachable(): bool
    {
        if (! app()->environment('local')) {
            return false;
        }

        return filter_var(env('DB_AUTO_SQLITE_WHEN_MYSQL_UNREACHABLE', true), FILTER_VALIDATE_BOOL);
    }

    /**
     * TCP probe to DB host:port (no credentials). Skipped when unix_socket is set.
     */
    protected function defaultMysqlLikeTcpReachable(): bool
    {
        $name = config('database.default');
        if (! in_array($name, ['mysql', 'mariadb'], true)) {
            return true;
        }
        $c = config('database.connections.'.$name);
        if (! empty($c['unix_socket'])) {
            return true;
        }
        $host = $c['host'] ?? null;
        if ($host === null && isset($c['write']['host'])) {
            $wh = $c['write']['host'];
            $host = is_array($wh) ? ($wh[0] ?? null) : $wh;
        }
        $host = is_string($host) && $host !== '' ? $host : (string) env('DB_HOST', '127.0.0.1');
        $port = (int) ($c['port'] ?? env('DB_PORT', 3306));
        if ($port < 1 || $port > 65535) {
            return true;
        }

        $errno = 0;
        $errstr = '';
        $fp = @fsockopen($host, $port, $errno, $errstr, 1.5);

        if (is_resource($fp)) {
            fclose($fp);

            return true;
        }

        return false;
    }

    protected function mysqlLikeWriteHost(): string
    {
        $name = config('database.default');
        $c = config('database.connections.'.$name);
        $host = $c['host'] ?? null;
        if ($host === null && isset($c['write']['host'])) {
            $wh = $c['write']['host'];
            $host = is_array($wh) ? ($wh[0] ?? null) : $wh;
        }

        return is_string($host) && $host !== '' ? $host : (string) env('DB_HOST', '127.0.0.1');
    }

    /**
     * Warn if MySQL is still configured with legacy tunnel port (3307). Direct connection uses 3306.
     */
    protected function ensureDatabaseConfigValid(): void
    {
        if (config('database.default') !== 'mysql') {
            return;
        }
        $port = config('database.connections.mysql.port', 3306);
        if ((string) $port === '3307') {
            \Illuminate\Support\Facades\Log::channel('single')->warning(
                'Database config: DB_PORT=3307 is the legacy SSH tunnel port. Use direct connection with DB_PORT=3306 and DB_HOST=your-db-server.'
            );
        }
    }

    /**
     * إذا كان ملف SQLite تالفاً (malformed) ونحن في الطرفية، فصل الاتصال وإعادة إنشاء القاعدة تلقائياً.
     * لا يُنفَّذ أثناء الاختبارات (testing) لتجنب استدعاء أوامر Artisan التي تطلب تأكيداً.
     */
    protected function autoRepairSqliteIfMalformed(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        try {
            DB::connection()->getPdo();
            DB::selectOne('SELECT 1 FROM sqlite_master LIMIT 1');

            return;
        } catch (QueryException $e) {
            if (! str_contains($e->getMessage(), 'database disk image is malformed')) {
                return;
            }
        } catch (\Throwable $e) {
            return;
        }

        DB::purge(config('database.default'));
        Artisan::call('db:fresh-sqlite', ['--seed' => true, '--force' => true]);
    }

    /**
     * Fail-safe: if Redis is configured but unavailable, fallback to file/sync without crashing.
     * Prevents 500s and "Too many open files" when Redis is down or storage is locked.
     */
    protected function ensureRedisFallbackSafe(): void
    {
        $cacheDriver = config('cache.default');
        $sessionDriver = config('session.driver');
        $queueDriver = config('queue.default');
        $broadcastDriver = config('broadcasting.default');

        $useRedis = in_array($cacheDriver, ['redis'], true)
            || in_array($sessionDriver, ['redis'], true)
            || in_array($queueDriver, ['redis'], true)
            || in_array($broadcastDriver, ['redis'], true);

        if (! $useRedis) {
            return;
        }

        try {
            if (! $this->app->bound('redis')) {
                throw new \RuntimeException('Redis not bound');
            }
            $redis = $this->app->make('redis')->connection('cache');
            $redis->ping();
        } catch (\Throwable $e) {
            if (config('app.debug')) {
                \Illuminate\Support\Facades\Log::channel('single')->warning('Redis unavailable, falling back to file/sync', [
                    'message' => $e->getMessage(),
                ]);
            }
            if ($cacheDriver === 'redis') {
                config(['cache.default' => 'file']);
            }
            if ($sessionDriver === 'redis') {
                config(['session.driver' => 'file']);
            }
            if ($queueDriver === 'redis') {
                config(['queue.default' => 'sync']);
            }
            if ($broadcastDriver === 'redis') {
                config(['broadcasting.default' => 'log']);
            }
        }
    }

    /**
     * جعل الكاش يعمل تلقائياً: إذا كان السائق database وغير متاح (SQLite أو جدول cache غير موجود)
     * نستخدم file تلقائياً حتى لا يفشل التطبيق.
     */
    protected function ensureCacheWorksAuto(): void
    {
        $driver = config('cache.default');

        if ($driver !== 'database') {
            return;
        }

        // مع SQLite: استخدم file للكاش لتخفيف الحمل وتجنب مشاكل الجدول
        if (config('database.default') === 'sqlite') {
            config(['cache.default' => 'file']);

            return;
        }

        // مع MySQL/MariaDB: تأكد أن جدول cache موجود، وإلا استخدم file
        try {
            $table = config('cache.stores.database.table', 'cache');
            if (! DB::getSchemaBuilder()->hasTable($table)) {
                config(['cache.default' => 'file']);
            }
        } catch (\Throwable $e) {
            config(['cache.default' => 'file']);
        }
    }

    /**
     * ضمان وجود جذر كاش الملفات (Laravel ينشئ المجلدات الفرعية عند الكتابة؛ إن غاب الجذر يفشل file_put_contents على Windows).
     */
    protected function ensureFileCacheDataDirectory(): void
    {
        if (config('cache.default') !== 'file') {
            return;
        }
        try {
            $root = storage_path('framework/cache/data');
            if (! is_dir($root)) {
                mkdir($root, 0755, true);
            }
        } catch (\Throwable) {
            // لا نُسقط التطبيق — NotificationController وغيره يتعاملان مع فشل الكتابة
        }
    }

    /**
     * Runtime validation: log once if storage or bootstrap/cache are not writable.
     */
    protected function ensureStorageWritableRuntime(): void
    {
        if (! app()->runningInConsole() && config('app.env') === 'production') {
            try {
                $storageOk = is_writable(storage_path('app'));
                $bootstrapCacheOk = is_dir(base_path('bootstrap/cache')) && is_writable(base_path('bootstrap/cache'));
                if (! $storageOk || ! $bootstrapCacheOk) {
                    \Illuminate\Support\Facades\Log::channel('single')->warning('Storage or bootstrap/cache not writable', [
                        'storage_app' => $storageOk,
                        'bootstrap_cache' => $bootstrapCacheOk,
                    ]);
                }
            } catch (\Throwable $e) {
                // do not crash boot
            }
        }
    }

    /**
     * Make __('branding.*') resolve from BrandingService (not static lang product names).
     */
    protected function registerDynamicBrandingTranslations(): void
    {
        try {
            if (! function_exists('branding')) {
                return;
            }
            $b = branding();
            $resolved = $b->get();
            $enLines = [
                'branding.company_name' => $resolved['displayName'],
                'branding.company_name_ar' => $resolved['displayNameAr'],
                'branding.short_name' => $resolved['shortName'],
                'branding.website_title' => $resolved['websiteTitle'],
                'branding.website_description' => $resolved['websiteDescription'],
                'branding.export_prefix' => $resolved['exportPrefix'],
                'branding.mobile_app_name' => $resolved['mobileAppName'],
            ];
            // Arabic locale: prefer AR display name for company_name
            $arLines = $enLines;
            $arLines['branding.company_name'] = $resolved['displayNameAr'] !== ''
                ? $resolved['displayNameAr']
                : $resolved['displayName'];

            \Illuminate\Support\Facades\Lang::addLines($enLines, 'en');
            \Illuminate\Support\Facades\Lang::addLines($arLines, 'ar');
        } catch (\Throwable $e) {
            // Boot must not fail when DB/files unavailable (tests, early artisan)
        }
    }
}
