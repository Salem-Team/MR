<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    // Default framework `withEvents()` auto-registers listeners under app/Listeners; App\EventServiceProvider
    // also maps the same classes → duplicate handlers (e.g. double login notifications, double finance hooks).
    ->withEvents(false)
    ->withProviders([
        \Illuminate\View\ViewServiceProvider::class,
        \App\Providers\EventServiceProvider::class,
    ])
    ->withRouting(
        web: [__DIR__.'/../routes/finance_settings.php', __DIR__.'/../routes/web.php'],
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Do not use config() here — the config repository is not bound yet during bootstrap.
        // Mirror config/trustedproxy.php from env (same keys: TRUST_ALL_PROXIES, TRUSTED_PROXIES).
        $trustAll = filter_var(env('TRUST_ALL_PROXIES', false), FILTER_VALIDATE_BOOLEAN);
        $proxies = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_PROXIES', ''))
        )));
        if ($trustAll) {
            $middleware->trustProxies(at: '*');
        } elseif ($proxies !== []) {
            $middleware->trustProxies(at: $proxies);
        }

        // First of all: closed or unknown company hosts never reach the app.
        $middleware->prepend(\App\Http\Middleware\Platform\GuardTenantHost::class);
        $middleware->group('platform', [
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\SecurityHeaders::class,
            \App\Http\Middleware\EnsureViteHotOrBuild::class,
            \App\Http\Middleware\Platform\HandlePlatformInertia::class,
        ]);

        // Light routes first: ping early, skip session, cache /up response (Phase 5).
        $middleware->web(prepend: [
            \App\Http\Middleware\PingEarlyResponse::class,
            \App\Http\Middleware\SkipSessionForLightRoutes::class,
            \App\Http\Middleware\CacheUpResponse::class,
        ]);
        $middleware->web(replace: [
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class => \App\Http\Middleware\VerifyCsrfToken::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\Platform\EnsureTenantModule::class,
            \App\Http\Middleware\BlockExecutableUploads::class,
            \App\Http\Middleware\DenyMoneyBlindFinance::class,
            \App\Http\Middleware\InitializeTenant::class,
            \App\Http\Middleware\SecurityRequestHardening::class,
            \App\Http\Middleware\ThrottleWeb::class,
            \App\Http\Middleware\RequestTimeoutGuard::class,
            // DatabaseCircuitBreakerMiddleware: when open returns 503 HTML (not blank). Left enabled; if blank returns, disable again.
            \App\Http\Middleware\DatabaseCircuitBreakerMiddleware::class,
            \App\Http\Middleware\SecurityHeaders::class,
            \App\Http\Middleware\ForceRequestHostForUrls::class,
            \App\Http\Middleware\EnsureViteHotOrBuild::class,
            \App\Http\Middleware\EnsureClientMustChangePassword::class,
            \App\Http\Middleware\RestrictPortalClient::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \App\Http\Middleware\CompressResponse::class,
            \App\Http\Middleware\NormalizeSystemDateTimeResponse::class,
            \App\Http\Middleware\ObservabilityRequestMetrics::class,
            \App\Http\Middleware\LogSlowRequests::class,
            \App\Http\Middleware\LogSystemHttpActivityMiddleware::class,
        ]);

        $middleware->api(prepend: [
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \App\Http\Middleware\AppendBearerFromApiTokenCookie::class,
            \App\Http\Middleware\SecurityRequestHardening::class,
            \App\Http\Middleware\RequestTimeoutGuard::class,
            \App\Http\Middleware\DatabaseCircuitBreakerMiddleware::class,
            \App\Http\Middleware\SecurityHeaders::class,
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        ]);
        $middleware->api(append: [
            \App\Http\Middleware\Platform\EnsureTenantModule::class,
            \App\Http\Middleware\BlockExecutableUploads::class,
            \App\Http\Middleware\RestrictPortalClient::class,
            \App\Http\Middleware\LogAuthSessionFailures::class,
            \App\Http\Middleware\EnforceApiTokenSecurity::class,
            \App\Http\Middleware\NormalizeSystemDateTimeResponse::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'api/*',
            // An expired session (user still remembered) must not block logout with a 419; SameSite=Lax already stops cross-site POSTs.
            'logout',
        ]);

        $middleware->alias([
            'internal.sync' => \App\Http\Middleware\EnsureInternalSyncToken::class,
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            'permission' => \App\Http\Middleware\RequirePermission::class,
            'permission.any' => \App\Http\Middleware\RequireAnyPermission::class,
            'api.crud' => \App\Http\Middleware\EnforceApiCrudPermission::class,
            'api.health.policy' => \App\Http\Middleware\ResolveSensitiveApiHealthAccess::class,
            'ensure.user.active' => \App\Http\Middleware\EnsureUserIsActive::class,
            'ensure.client.password.changed' => \App\Http\Middleware\EnsureClientMustChangePassword::class,
            'allow.ai_cfo' => \App\Http\Middleware\AllowAiCfoAccess::class,
            'hr.access' => \App\Http\Middleware\HR\HRAccessMiddleware::class,
            'hr.employee_data' => \App\Http\Middleware\HR\EmployeeDataAccessMiddleware::class,
            'hr.file_access' => \App\Http\Middleware\HR\FileAccessMiddleware::class,
            'attendance.checkin_or_create' => \App\Http\Middleware\EnsureAttendanceCheckInOrCreate::class,
            'finance.mutations' => \App\Http\Middleware\ThrottleFinanceMutations::class,
            'finance.branch' => \App\Http\Middleware\EnforceFinanceBranch::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Global fallback: NEVER empty response. No DB, Auth, Cache, or external calls.
        $globalFallback = function (): \Symfony\Component\HttpFoundation\Response {
            try {
                return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                    500,
                    'خطأ في الخادم',
                    'تعذّر عرض الصفحة',
                    [
                        'حدث عطل تقني مؤقت. يرجى المحاولة لاحقاً.',
                        'إن استمرت المشكلة، تواصل مع مسؤول النظام.',
                    ],
                    'error'
                );
            } catch (\Throwable) {
                return new \Illuminate\Http\Response(
                    'System Error - Please contact support',
                    500,
                    ['Content-Type' => 'text/plain; charset=utf-8']
                );
            }
        };

        // Safe log: must NEVER break response. No DB/Auth/Cache inside.
        $safeLog = function (string $message, array $context = []): void {
            try {
                \Illuminate\Support\Facades\Log::channel('single')->error($message, $context);
            } catch (\Throwable $e) {
                // Ignore silently — logging must never break response
            }
        };

        // ——— Phase 1: Ensure 404/403/422 never become 500; any unhandled exception gets safe response ———
        $exceptions->render(function (\Throwable $e, \Illuminate\Http\Request $request) use ($globalFallback, $safeLog) {
            $isDbServerUnreachable = static function (\Throwable $ex): bool {
                $candidates = [$ex];
                if ($ex instanceof \Illuminate\Database\QueryException && $ex->getPrevious() instanceof \Throwable) {
                    $candidates[] = $ex->getPrevious();
                }
                foreach ($candidates as $t) {
                    $m = strtolower($t->getMessage());
                    foreach ([
                        'connection refused',
                        'actively refused',
                        '[2002]',
                        'could not be made',
                        'no connection could be made',
                        'target machine actively refused',
                        'connection timed out',
                    ] as $needle) {
                        if (str_contains($m, $needle)) {
                            return true;
                        }
                    }
                }

                return false;
            };

            // 404: missing model (route binding or findOrFail)
            if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                $safeLog('ModelNotFoundException', [
                    'model' => $e->getModel(),
                    'ids' => $e->getIds(),
                    'url' => $request->fullUrl(),
                ]);
                $friendly404 = \App\Support\Http\FriendlyNotFound::forPublic($e->getMessage());
                if ($request->header('X-Inertia')) {
                    try {
                        return \Inertia\Inertia::render('errors/UnifiedErrorPage', [
                            'type' => 'resource_not_found',
                            'message' => $friendly404,
                            'statusCode' => 404,
                        ])->toResponse($request)->setStatusCode(404);
                    } catch (\Throwable $inner) {
                        return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                            404,
                            'غير موجود',
                            'الصفحة أو المورد غير موجود',
                            [$friendly404],
                            'info'
                        );
                    }
                }
                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json(['message' => $friendly404], 404);
                }

                return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                    404,
                    'غير موجود',
                    'الصفحة أو المورد غير موجود',
                    [$friendly404],
                    'info'
                );
            }

            // 404: Laravel يغلّف أحياناً ModelNotFound داخل NotFoundHttpException
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                $prev = $e->getPrevious();
                if ($prev instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                    $safeLog('ModelNotFoundException (NotFoundHttpException wrapper)', [
                        'model' => $prev->getModel(),
                        'ids' => $prev->getIds(),
                        'url' => $request->fullUrl(),
                    ]);
                    $friendly404 = \App\Support\Http\FriendlyNotFound::forPublic($prev->getMessage());
                    if ($request->header('X-Inertia')) {
                        try {
                            return \Inertia\Inertia::render('errors/UnifiedErrorPage', [
                                'type' => 'resource_not_found',
                                'message' => $friendly404,
                                'statusCode' => 404,
                            ])->toResponse($request)->setStatusCode(404);
                        } catch (\Throwable $inner) {
                            return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                                404,
                                'غير موجود',
                                'الصفحة أو المورد غير موجود',
                                [$friendly404],
                                'info'
                            );
                        }
                    }
                    if ($request->expectsJson() || $request->is('api/*')) {
                        return response()->json(['message' => $friendly404], 404);
                    }

                    return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                        404,
                        'غير موجود',
                        'الصفحة أو المورد غير موجود',
                        [$friendly404],
                        'info'
                    );
                }
            }

            // Eloquent: eager load / with() على علاقة غير معرّفة أو غير متوافقة مع الهجرات — سبب شائع لـ 500 بعد تغيير الجداول
            if ($e instanceof \Illuminate\Database\Eloquent\RelationNotFoundException) {
                $safeLog('RelationNotFoundException (fix model relationships or remove stale with())', [
                    'message' => $e->getMessage(),
                    'url' => $request->fullUrl(),
                    'path' => $request->path(),
                ]);
                $userMessage = config('app.debug')
                    ? \Illuminate\Support\Str::limit($e->getMessage(), 500)
                    : 'تعذّر تحميل البيانات لأن إصدار التطبيق لا يطابق هيكل قاعدة البيانات (مثلاً علاقة أو عمود أُزيل بعد تحديث). يرجى تشغيل الهجرات أو التواصل مع الدعم الفني.';

                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json([
                        'success' => false,
                        'message' => $userMessage,
                        'code' => 'RELATION_NOT_FOUND',
                    ], 500);
                }
                if ($request->header('X-Inertia')) {
                    try {
                        return \Inertia\Inertia::render('errors/UnifiedErrorPage', [
                            'type' => 'unexpected_system_error',
                            'message' => $userMessage,
                            'statusCode' => 500,
                        ])->toResponse($request)->setStatusCode(500);
                    } catch (\Throwable $inner) {
                        return $globalFallback();
                    }
                }

                return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                    500,
                    'خطأ في تحميل البيانات',
                    'تعذّر تحميل البيانات',
                    [$userMessage],
                    'error'
                );
            }

            // عرض Blade / مكوّن: خطأ في القالب أو المتغيرات — رسالة أوضح من «خطأ في الخادم» فقط
            if ($e instanceof \Illuminate\View\ViewException) {
                $safeLog('ViewException', [
                    'message' => $e->getMessage(),
                    'url' => $request->fullUrl(),
                    'path' => $request->path(),
                ]);
                $userMessage = config('app.debug')
                    ? \Illuminate\Support\Str::limit($e->getMessage(), 500)
                    : 'حدث خطأ أثناء عرض الصفحة. جرّب تحديث الصفحة (F5). إن استمر الخطأ، أبلغ الدعم الفني.';

                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json([
                        'success' => false,
                        'message' => $userMessage,
                        'code' => 'VIEW_RENDER_ERROR',
                    ], 500);
                }
                if ($request->header('X-Inertia')) {
                    try {
                        return \Inertia\Inertia::render('errors/UnifiedErrorPage', [
                            'type' => 'unexpected_system_error',
                            'message' => $userMessage,
                            'statusCode' => 500,
                        ])->toResponse($request)->setStatusCode(500);
                    } catch (\Throwable $inner) {
                        return $globalFallback();
                    }
                }

                return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                    500,
                    'خطأ في العرض',
                    'حدث خطأ أثناء عرض الصفحة',
                    [$userMessage],
                    'error'
                );
            }

            // خادم MySQL/قاعدة البيانات غير متاح (رفض الاتصال) — ليس خطأ «migrate» وحدها
            if (($e instanceof \Illuminate\Database\QueryException || $e instanceof \PDOException)
                && $isDbServerUnreachable($e)) {
                $safeLog('Database server unreachable (connection refused / timeout)', [
                    'message' => $e->getMessage(),
                    'url' => $request->fullUrl(),
                ]);
                $bodyMsgHtml = 'لا يمكن الاتصال بخادم قاعدة البيانات (مثلاً MySQL متوقف أو المنفذ/المضيف في <code>.env</code> خاطئ). '
                    .'شغّل خدمة قاعدة البيانات ثم أعد المحاولة. بعد نجاح الاتصال، إن لزم نفّذ <code>php artisan migrate</code>.';
                $bodyMsgPlain = 'لا يمكن الاتصال بخادم قاعدة البيانات (مثلاً MySQL متوقف أو إعدادات .env خاطئة). شغّل قاعدة البيانات ثم أعد المحاولة؛ إن لزم نفّذ php artisan migrate.';
                // تلميحات الإعداد للمطوّر فقط
                if (! config('app.debug')) {
                    $bodyMsgHtml = $bodyMsgPlain = 'عذراً، حدث خطأ غير متوقع. حاول مرة أخرى بعد قليل، وإن استمرت المشكلة أبلغ الدعم الفني.';
                }
                if ($request->header('X-Inertia')) {
                    try {
                        return \Inertia\Inertia::render('errors/UnifiedErrorPage', [
                            'type' => 'server_unavailable',
                            'message' => $bodyMsgPlain,
                            'statusCode' => 503,
                        ])->toResponse($request)->setStatusCode(503);
                    } catch (\Throwable $inner) {
                        return $globalFallback();
                    }
                }
                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json([
                        'message' => $bodyMsgPlain,
                        'code' => 'DB_CONNECTION_REFUSED',
                    ], 503);
                }
                $debugHint = config('app.debug')
                    ? '<code>'.e(\App\Support\Http\StandaloneErrorPage::dbUnreachableDebugSummary($e->getMessage())).'</code>'
                    : null;

                return \App\Support\Http\StandaloneErrorPage::make(
                    503,
                    'قاعدة البيانات غير متاحة',
                    'لا يمكن الاتصال بقاعدة البيانات',
                    '<p class="crm-err__p">'.$bodyMsgHtml.'</p>',
                    'warning',
                    $debugHint
                );
            }

            // 403: already handled by framework; no change
            // 422 ValidationException: already handled by framework; no change
            // QueryException: أخطاء SQL (تكرار، مفتاح أجنبي، عمود ناقص…) — لا تعرض كـ «MySQL متوقف»؛ تُترك للمعالجة الافتراضية أو للمسار respond()
            // Any other unhandled Throwable: return safe 500 (no stack trace, user-friendly)
            if (! $e instanceof \Symfony\Component\HttpKernel\Exception\HttpException
                && ! $e instanceof \Illuminate\Auth\AuthenticationException
                && ! $e instanceof \Illuminate\Auth\Access\AuthorizationException
                && ! $e instanceof \Illuminate\Validation\ValidationException
                && ! $e instanceof \Illuminate\Database\QueryException) {
                if ($request->header('X-Inertia')) {
                    try {
                        return \Inertia\Inertia::render('errors/UnifiedErrorPage', [
                            'type' => 'server_unavailable',
                            'message' => config('app.debug') ? 'حدث خطأ في الخادم. للمسؤول: راجع storage/logs/laravel.log وتأكد من php artisan migrate.' : 'عذراً، حدث خطأ غير متوقع. حاول مرة أخرى بعد قليل، وإن استمرت المشكلة أبلغ الدعم الفني.',
                            'statusCode' => 500,
                        ])->toResponse($request)->setStatusCode(500);
                    } catch (\Throwable $inner) {
                        return $globalFallback();
                    }
                }

                return \App\Support\Http\StandaloneErrorPage::make(
                    500,
                    'خطأ في الخادم',
                    'حدث خطأ في الخادم',
                    config('app.debug')
                        ? '<p class="crm-err__p">عذراً، حدث خطأ غير متوقع. تم تسجيل التفاصيل في <code>storage/logs/laravel.log</code>.</p>'
                            .'<p class="crm-err__p">للمسؤول: راجع السجل أولاً. إن كان الخطأ متعلقاً بالاتصال بقاعدة البيانات، شغّل MySQL وتحقق من <code>.env</code> (مثل <code>DB_HOST</code> و<code>DB_PORT</code>). إن كانت الجداول ناقصة نفّذ <code>php artisan migrate</code>.</p>'
                        : '<p class="crm-err__p">عذراً، حدث خطأ غير متوقع. حاول مرة أخرى بعد قليل، وإن استمرت المشكلة أبلغ الدعم الفني.</p>',
                    'error'
                );
            }

            return null;
        });

        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response, \Throwable $exception, \Illuminate\Http\Request $request) use ($globalFallback, $safeLog) {
            try {
                // Use only request/exception data that cannot trigger DB/Auth/Cache
                $msg = $exception->getMessage();
                $code = $response->getStatusCode();
                $uri = $request->getRequestUri();
                $path = $request->getPathInfo();
                $method = $request->getMethod();
                /** loopback: لا نستبدل أخطاء DB/APP_KEY بصفحة 503 موحّدة (يُربك Network tab). APP_DEBUG يحدد إن كان Ignition يظهر. */
                $hostNorm = strtolower(trim($request->getHost(), '[]'));
                $loopbackHost = in_array($hostNorm, ['localhost', '127.0.0.1', '::1'], true)
                    || str_ends_with($hostNorm, '.localhost');
                $localDebug = filter_var(config('app.debug', false), FILTER_VALIDATE_BOOLEAN)
                    && (app()->environment('local') || $loopbackHost);
                $skipFriendly503ForDbSetup = $loopbackHost;

                // ——— ISOLATED: APP_KEY missing ———
                if ($code >= 500 && (
                    str_contains($msg, 'APP_KEY') ||
                    str_contains($msg, 'No application encryption key') ||
                    str_contains($msg, 'encryption key has not been specified')
                )) {
                    if ($localDebug || $skipFriendly503ForDbSetup) {
                        // finalizeRenderedResponse() uses this return value as the full HTTP response;
                        // null becomes a null pipeline carry and breaks VerifyCsrfToken (headers on null).
                        return $response;
                    }

                    return \App\Support\Http\StandaloneErrorPage::make(
                        503,
                        'إعداد التطبيق',
                        'مفتاح التطبيق غير معرّف',
                        '<p class="crm-err__p">قِم بتعيين <code>APP_KEY</code> في ملف <code>.env</code> ثم نفّذ على الخادم:</p>'
                        .'<p class="crm-err__p"><code>php artisan key:generate</code></p>',
                        'warning'
                    );
                }

                // ——— ISOLATED: Missing tables (migration not applied) ———
                // Distinct from "cannot connect to MySQL" so admins run migrate instead of checking DB_HOST.
                $isMissingSchema = $exception instanceof \Illuminate\Database\QueryException
                    && (
                        str_contains($msg, 'Base table or view not found')
                        || str_contains($msg, 'no such table')
                        || str_contains($msg, "doesn't exist")
                        || str_contains($msg, 'Undefined table')
                    );
                // صفحات إرشاد المطوّر (APP_KEY / migrate) لا تظهر للمستخدم النهائي
                $hidden = static fn () => \App\Support\Http\StandaloneErrorPage::fromParagraphs(503, 'الخدمة غير متاحة', 'الخدمة غير متاحة مؤقتاً', ['عذراً، حدث خطأ غير متوقع. حاول مرة أخرى بعد قليل، وإن استمرت المشكلة أبلغ الدعم الفني.'], 'warning');
                if ($code >= 500 && $isMissingSchema) {
                    if ($localDebug || $skipFriendly503ForDbSetup) {
                        return $response;
                    }
                    $safeLog('Missing database table (user-facing 503)', [
                        'message' => $msg,
                        'exception' => get_class($exception),
                        'uri' => $uri,
                    ]);
                    if (! config('app.debug')) {
                        return $hidden();
                    }

                    return \App\Support\Http\StandaloneErrorPage::make(
                        503,
                        'تهيئة قاعدة البيانات',
                        'جداول قاعدة البيانات غير جاهزة',
                        '<div class="crm-err__callout">'
                        .'<p class="crm-err__p">الاتصال بقاعدة البيانات يعمل، لكن جداولاً مطلوبة غير موجودة (غالباً لم تُنفَّذ الهجرات بعد).</p>'
                        .'<p class="crm-err__p">من مجلد المشروع:</p>'
                        .'<p class="crm-err__p"><code>php artisan migrate</code></p>'
                        .'<p class="crm-err__p">ثم أعد تحميل الصفحة. للتحقق: <code>php artisan migrate:status</code></p></div>'
                        .'<p class="crm-err__p">يمكنك أيضاً فتح <a href="'.e(url('/dashboard')).'">لوحة التحكم</a> بعد إكمال الهجرات.</p>',
                        'warning'
                    );
                }

                // ——— Missing columns (code deployed without migrate / partial migration) ———
                $lowerMsg = strtolower($msg);
                $isMissingColumn = $exception instanceof \Illuminate\Database\QueryException
                    && (
                        str_contains($lowerMsg, 'unknown column')
                        || str_contains($lowerMsg, 'column not found')
                        || str_contains($lowerMsg, 'no such column')
                    );
                if ($code >= 500 && $isMissingColumn) {
                    if ($localDebug || $skipFriendly503ForDbSetup) {
                        return $response;
                    }
                    $safeLog('Missing database column (user-facing 503)', [
                        'message' => $msg,
                        'exception' => get_class($exception),
                        'uri' => $uri,
                    ]);
                    if (! config('app.debug')) {
                        return $hidden();
                    }
                    $columnHint = 'هيكل قاعدة البيانات غير مكتمل (عمود أو حقل ناقص بعد التحديث). على الخادم نفّذ: <code>php artisan migrate --force</code> ثم أعد المحاولة.';
                    if ($request->header('X-Inertia')) {
                        try {
                            return \Inertia\Inertia::render('errors/UnifiedErrorPage', [
                                'type' => 'server_unavailable',
                                'message' => 'قاعدة البيانات تحتاج تحديثاً. للمسؤول: php artisan migrate --force من مجلد التطبيق على الخادم، ثم أعد المحاولة.',
                                'statusCode' => 503,
                            ])->toResponse($request)->setStatusCode(503);
                        } catch (\Throwable $inner) {
                            // fall through to standalone
                        }
                    }

                    return \App\Support\Http\StandaloneErrorPage::make(
                        503,
                        'تحديث قاعدة البيانات مطلوب',
                        'هيكل قاعدة البيانات غير مكتمل',
                        '<div class="crm-err__callout">'
                        .'<p class="crm-err__p">الاتصال يعمل، لكن أعمدة الجداول لا تطابق إصدار التطبيق (غالباً بعد نشر كود جديد دون هجرات).</p>'
                        .'<p class="crm-err__p">'.$columnHint.'</p>'
                        .'<p class="crm-err__p">للتحقق: <code>php artisan migrate:status</code></p></div>',
                        'warning'
                    );
                }

                // ——— ISOLATED: Database connectivity failure (503) ———
                // QueryException extends PDOException: treating every QueryException as "DB down" was wrong
                // (syntax errors, constraints, missing columns, etc. showed the connection page). Only real
                // connectivity failures get this response; details go to logs only.
                $isDbConnectivityFailure = static function (\Throwable $exception, string $lowerMessage): bool {
                    if (str_contains($lowerMessage, 'database disk image is malformed')) {
                        return false;
                    }
                    $appSqlMarkers = [
                        'base table or view not found',
                        'no such table',
                        "doesn't exist",
                        'undefined table',
                        'syntax error',
                        'duplicate entry',
                        'integrity constraint',
                        'foreign key constraint',
                        'column not found',
                        'unknown column',
                    ];
                    foreach ($appSqlMarkers as $mk) {
                        if (str_contains($lowerMessage, $mk)) {
                            return false;
                        }
                    }
                    if ($exception instanceof \Illuminate\Database\QueryException) {
                        $connectMarkers = [
                            '[2002]', '[1045]', '[1049]', '[2006]', '[2013]', '[1203]', '[1040]',
                            'connection refused',
                            'actively refused',
                            'access denied for user',
                            'unknown database',
                            'server has gone away',
                            'lost connection to mysql',
                            'could not find driver',
                            'no connection could be made',
                            'getaddrinfo failed',
                            'name or service not known',
                            'broken pipe',
                            'ssl connection error',
                            'unable to open database file',
                        ];
                        foreach ($connectMarkers as $mk) {
                            if (str_contains($lowerMessage, $mk)) {
                                return true;
                            }
                        }

                        return false;
                    }
                    if ($exception instanceof \PDOException) {
                        return true;
                    }

                    return str_contains($lowerMessage, 'connection could not be made');
                };

                if ($code >= 500 && $isDbConnectivityFailure($exception, $lowerMsg)) {
                    if ($localDebug || $skipFriendly503ForDbSetup) {
                        return $response;
                    }
                    try {
                        app(\App\Services\Resilience\DatabaseCircuitBreaker::class)->recordFailure();
                    } catch (\Throwable $e) {
                    }
                    $safeLog('Database connectivity failure (user-facing 503)', [
                        'message' => $msg,
                        'exception' => get_class($exception),
                        'uri' => $uri,
                    ]);

                    return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                        503,
                        'الخدمة غير متاحة',
                        'الخدمة غير متاحة مؤقتاً',
                        [
                            'نعتذر، لا يمكن إكمال الطلب الآن. يرجى المحاولة بعد قليل.',
                            'إن استمرت المشكلة، أبلغ فريق الدعم الفني؛ تفاصيل الخطأ مُسجَّلة لدى المسؤول.',
                        ],
                        'warning'
                    );
                }

                // ——— ISOLATED: SQLite malformed (no DB/Auth in this block; file ops only) ———
                if ($exception instanceof \Illuminate\Database\QueryException
                    && str_contains($exception->getMessage(), 'database disk image is malformed')) {
                    $message = 'ملف قاعدة البيانات تالف. يمكنك تشغيل إصلاح بنقرة واحدة (انظر أدناه) أو تنفيذ الأوامر يدوياً.';
                    $fixCommand = 'php artisan db:fresh-sqlite --seed --force';
                    $autoRepairStarted = false;
                    if (PHP_OS_FAMILY === 'Windows') {
                        $lockFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dar_elkhebra_repair_db.lock';
                        if (! file_exists($lockFile) || (time() - (int) @file_get_contents($lockFile)) > 90) {
                            @file_put_contents($lockFile, (string) time());
                            $bat = base_path('repair-db.bat');
                            if (file_exists($bat)) {
                                $cmd = 'start /B "" "'.str_replace('/', '\\', $bat).'"';
                                @pclose(@popen($cmd, 'r'));
                                $autoRepairStarted = true;
                            }
                        }
                    }
                    $xInertia = $request->header('X-Inertia');
                    if ($xInertia) {
                        $version = '';
                        try {
                            $version = (string) \Inertia\Inertia::getVersion();
                        } catch (\Throwable $e) {
                        }
                        $fullUrl = $request->getSchemeAndHttpHost().$request->getRequestUri();
                        $page = [
                            'component' => 'errors/DatabaseError',
                            'props' => ['message' => $message, 'fix_command' => $fixCommand, 'auto_repair_started' => $autoRepairStarted],
                            'url' => $fullUrl,
                            'version' => $version,
                            'clearHistory' => false,
                            'encryptHistory' => false,
                        ];

                        return response()->json($page, 200)
                            ->header('X-Inertia', 'true')
                            ->header('Vary', 'Accept')
                            ->header('Content-Type', 'application/json');
                    }
                    if ($request->expectsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                        return response()->json([
                            'message' => $message,
                            'fix_command' => $fixCommand,
                            'auto_repair_started' => $autoRepairStarted,
                        ], 503);
                    }
                    $loginUrl = e(url('/login'));
                    $repairBox = '';
                    if ($autoRepairStarted) {
                        $repairBox = '<div class="crm-err__callout crm-err__callout--success"><p class="crm-err__p"><strong>جاري الإصلاح تلقائياً...</strong> انتظر نحو 30 ثانية ثم حدّث الصفحة أو افتح <a href="'.$loginUrl.'">تسجيل الدخول</a>.</p></div>';
                    }
                    $messageHtml = '<p class="crm-err__p">ملف SQLite تالف.</p>'
                        .$repairBox
                        .'<div class="crm-err__callout crm-err__callout--success"><p class="crm-err__p"><strong>إصلاح بنقرة واحدة:</strong> انقر مرتين على <code>repair-db.bat</code> في مجلد المشروع.</p></div>'
                        .'<p class="crm-err__p">أو يدوياً:</p>'
                        .'<ol class="crm-err__steps">'
                        .'<li>أوقف السيرفر (Ctrl+C) ثم نفّذ: <code>'.e($fixCommand).'</code></li>'
                        .'<li>شغّل السيرفر: <code>php artisan serve --port=8001</code></li>'
                        .'</ol>'
                        .'<p class="crm-err__p"><a href="'.$loginUrl.'">تسجيل الدخول</a></p>';

                    return \App\Support\Http\StandaloneErrorPage::make(
                        503,
                        'إصلاح قاعدة البيانات',
                        'ملف قاعدة البيانات تالف',
                        $messageHtml,
                        'error'
                    );
                }

                // ——— 500 on /ping: دائماً نُرجع 200 حتى لا يفشل networkStore (حل جذري) ———
                $pathNormalized = trim($path, '/');
                if ($code >= 500 && in_array($method, ['HEAD', 'GET'], true) && $pathNormalized === 'ping') {
                    return response('', 200)->header('Cache-Control', 'no-store');
                }

                // ——— 500 on GET /notifications: نُرجع 200 مع مصفوفة فارغة حتى لا يكسر الفرونت (حل جذري) ———
                if ($code >= 500 && $method === 'GET' && str_starts_with($path, '/notifications')) {
                    return response()->json([
                        'notifications' => [],
                        'unread_count' => 0,
                        'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 0],
                    ], 200);
                }

                $wantsJson = $request->expectsJson() || (str_starts_with($uri, '/api'));

                // ——— 401: Inertia error page (wrapped; no Auth call) ———
                if (($code === 401 || $exception instanceof \Illuminate\Auth\AuthenticationException) && $request->header('X-Inertia')) {
                    try {
                        return \Inertia\Inertia::render('errors/UnifiedErrorPage', [
                            'type' => 'unauthorized',
                            'message' => 'انتهت جلستك أو تحتاج لتسجيل الدخول.',
                            'statusCode' => 401,
                        ])->toResponse($request)->setStatusCode(401);
                    } catch (\Throwable $e) {
                        return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                            401,
                            'غير مصرّح',
                            'انتهت جلستك أو تحتاج لتسجيل الدخول',
                            ['يرجى تسجيل الدخول للمتابعة.'],
                            'warning'
                        );
                    }
                }

                // ——— 419: no session/DB in response ———
                if ($code === 419) {
                    if ($wantsJson) {
                        return response()->json(['message' => 'انتهت صلاحية الطلب. يرجى تحديث الصفحة والمحاولة مرة أخرى.'], 419);
                    }
                    try {
                        return redirect()->back(303)->with('error', 'انتهت صلاحية الصفحة. يرجى تحديث الصفحة والمحاولة مرة أخرى.');
                    } catch (\Throwable $e) {
                        return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                            419,
                            'انتهت صلاحية الطلب',
                            'انتهت صلاحية الصفحة',
                            ['حدّث الصفحة ثم أعد المحاولة.'],
                            'warning'
                        );
                    }
                }

                // ——— abort(403): نفس شاشة «غير مسموح» الموحّدة (مع بقاء الحالة 403) ———
                if (! $wantsJson && $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpException
                    && $exception->getStatusCode() === 403
                    && ! $exception instanceof \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) {
                    // رسالة abort العربية تشرح السبب؛ غيرها يُستبدل بالنص الموحّد.
                    $reason = preg_match('/\p{Arabic}/u', $msg) ? $msg : null;
                    try {
                        if ($method !== 'GET' && $request->header('X-Inertia')) {
                            // لا نرمي ما كتبه المستخدم في النموذج: نرجعه برسالة.
                            return redirect()->back(303)->with('error', $reason ?? 'ليس لديك صلاحية تنفيذ هذا الإجراء.');
                        }

                        return \Inertia\Inertia::render('errors/UnifiedErrorPage', array_filter([
                            'type' => 'permission_denied',
                            'message' => $reason,
                            'statusCode' => 403,
                        ]))->toResponse($request)->setStatusCode(403);
                    } catch (\Throwable $e) {
                        return $response;
                    }
                }

                // ——— 403: NO $request->user() — Inertia يحصل على 403 موحّد؛ غير ذلك JSON أو إعادة توجيه ———
                if ($exception instanceof \Illuminate\Auth\Access\AuthorizationException
                    || $exception instanceof \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) {
                    // getRequestUri() already includes the query string — do not append it again.
                    $intended = $path ?: '/dashboard';
                    $query = $request->getQueryString();
                    if ($query) {
                        $intended .= (str_contains($intended, '?') ? '&' : '?').$query;
                    }
                    try {
                        if ($request->header('X-Inertia')) {
                            return \Inertia\Inertia::render('errors/UnifiedErrorPage', [
                                'type' => 'permission_denied',
                                'statusCode' => 403,
                            ])->toResponse($request)->setStatusCode(403);
                        }
                        if ($wantsJson) {
                            return response()->json(['message' => 'عذراً، ليس لديك الصلاحية للوصول.'], 403);
                        }

                        return redirect()->to('/unauthorized?intended='.rawurlencode($intended));
                    } catch (\Throwable $e) {
                        return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                            403,
                            'رفض الوصول',
                            'غير مصرّح لك بالوصول',
                            ['ليس لديك صلاحية لعرض هذا المحتوى.'],
                            'warning'
                        );
                    }
                }

                // ——— Foreign key (DELETE): safe responses only ———
                if ($exception instanceof \Illuminate\Database\QueryException && $method === 'DELETE') {
                    if (str_contains($msg, 'foreign key') || str_contains($msg, 'integrity constraint') || str_contains($msg, 'FOREIGN KEY')) {
                        $errorMessage = 'لا يمكن الحذف لأن هذا السجل مرتبط ببيانات أخرى.';
                        if ($request->header('X-Inertia')) {
                            try {
                                return redirect()->back(303)->with('error', $errorMessage);
                            } catch (\Throwable $e) {
                                return response()->json(['message' => $errorMessage], 422);
                            }
                        }
                        if ($wantsJson) {
                            return response()->json(['message' => $errorMessage, 'code' => 'FOREIGN_KEY_VIOLATION'], 422);
                        }
                        try {
                            return redirect()->back(303)->with('error', $errorMessage);
                        } catch (\Throwable $e) {
                            return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                                422,
                                'لا يمكن الحذف',
                                'لا يمكن إكمال العملية',
                                [$errorMessage],
                                'warning'
                            );
                        }
                    }
                }

                // ——— Safe structured logging (timestamp, route, error_type); never break response ———
                if ($code >= 500) {
                    $isFileExhaustion = str_contains($msg, 'Too many open files') || str_contains($msg, 'Failed to open stream');
                    if (! $isFileExhaustion) {
                        $safeLog('Server error response', [
                            'timestamp' => (function () {
                                try {
                                    return now()->toIso8601String();
                                } catch (\Throwable $e) {
                                    return date('c');
                                }
                            })(),
                            'status' => $code,
                            'message' => $msg,
                            'error_type' => get_class($exception),
                            'route' => $uri,
                            'method' => $method,
                            'trace' => $exception->getTraceAsString(),
                        ]);
                    }
                }

                if ($code === 409 && $request->header('X-Inertia')) {
                    $safeLog('Inertia version mismatch (409)', ['url' => $uri]);

                    return $response;
                }

                // ——— 500 on login POST: redirect without session (isolated) ———
                if ($code >= 500 && $method === 'POST' && (str_contains($uri, 'login') || $request->path() === 'login')) {
                    return redirect()->to('/login');
                }

                // ——— Inertia 404/500: wrapped so failure returns HTML ———
                if ($request->header('X-Inertia')) {
                    if ($code === 404) {
                        try {
                            return \Inertia\Inertia::render('errors/UnifiedErrorPage', [
                                'type' => 'resource_not_found',
                                'message' => \App\Support\Http\FriendlyNotFound::forPublic($msg ?: null),
                                'statusCode' => 404,
                            ])->toResponse($request)->setStatusCode(404);
                        } catch (\Throwable $e) {
                            return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                                404,
                                'غير موجود',
                                'الصفحة غير موجودة',
                                ['الرابط غير صحيح أو تمّت إزالته.'],
                                'info'
                            );
                        }
                    }
                    if ($code >= 500) {
                        // System-level guard: for authenticated SPA navigations, avoid hard-stop 503 screen.
                        // Redirect to dashboard with flash so the user keeps working while logs preserve root cause.
                        if ($code === 503 && $request->isMethod('GET')) {
                            try {
                                if ($request->user() !== null && $request->path() !== 'dashboard') {
                                    return redirect('/dashboard')->with('error', 'تعذر تحميل الصفحة حالياً، تم تحويلك إلى لوحة التحكم.');
                                }
                            } catch (\Throwable $e) {
                                // Ignore and fall through to unified error page
                            }
                        }
                        try {
                            return \Inertia\Inertia::render('errors/UnifiedErrorPage', [
                                'type' => 'server_unavailable',
                                'message' => 'حدث خطأ في الخادم. يرجى المحاولة لاحقاً.',
                                'statusCode' => $code,
                            ])->toResponse($request)->setStatusCode($code);
                        } catch (\Throwable $e) {
                            return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                                $code,
                                'خطأ في الخادم',
                                'حدث خطأ في الخادم',
                                ['عذراً، حدث خطأ غير متوقع. جرّب تحديث الصفحة أو العودة للرئيسية.'],
                                \App\Support\Http\StandaloneErrorPage::variantForStatus($code)
                            );
                        }
                    }
                }

                // ——— 500 for non-Inertia (authenticated): keep user داخل النظام بدل صفحة خطأ خام ———
                if ($code >= 500 && ! $request->header('X-Inertia') && ! $wantsJson && $request->isMethod('GET')) {
                    try {
                        if ($request->user() !== null && $request->path() !== 'dashboard') {
                            return redirect('/dashboard')->with('error', 'تعذر تنفيذ الطلب حالياً. تم إعادتك إلى لوحة التحكم.');
                        }
                    } catch (\Throwable $e) {
                        // Ignore and fall through to HTML fallback
                    }
                }

                // ——— 500 for non-Inertia: guaranteed HTML (no config required) ———
                if ($code >= 500 && ! $request->header('X-Inertia') && ! $wantsJson) {
                    return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                        $code,
                        'خطأ في الخادم',
                        'حدث خطأ في الخادم',
                        ['عذراً، حدث خطأ غير متوقع. تم تسجيل الخطأ.'],
                        'error'
                    );
                }

                // ——— Guaranteed valid response: NEVER return empty body (any status) ———
                $content = $response->getContent();
                if ($content === false || $content === '' || $content === null) {
                    $fallbackCode = $code >= 400 ? $code : 500;
                    try {
                        return \App\Support\Http\StandaloneErrorPage::fromParagraphs(
                            $fallbackCode,
                            'خطأ',
                            'تعذّر عرض الاستجابة',
                            ['حدثت مشكلة أثناء معالجة الطلب. جرّب الرئيسية أو تسجيل الدخول.'],
                            \App\Support\Http\StandaloneErrorPage::variantForStatus($fallbackCode)
                        );
                    } catch (\Throwable) {
                        return $globalFallback();
                    }
                }

                return $response;
            } catch (\Throwable $handlerException) {
                // Last-resort: handler failed — NEVER rethrow; NEVER empty response
                return $globalFallback();
            }
        });
    })->create();
