<?php

namespace App\Http\Middleware;

use App\Models\AttendanceLog;
use App\Models\BlogSectionSetting;
use App\Models\Custody;
use App\Models\Permission;
use App\Models\SiteContactInfo;
use App\Models\User;
use App\Services\AdaptiveUxService;
use App\Services\PermissionRegistryService;
use App\Services\Resilience\LoadAwareness;
use App\Support\CacheKeyRegistry;
use App\Support\NotificationPayloadSanitizer;
use App\Support\Platform\PlatformSettings;
use App\Support\Platform\Tenancy;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Handle an incoming request.
     * في التطوير: منع كاش الصفحة بالكامل عشان التعديلات تظهر فوراً.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = parent::handle($request, $next);

        if ($response instanceof Response) {
            if (config('app.debug')) {
                // لا تُلغِ كاش الصفحات العامة إذا ضبط المسار public (لاندينغ، /services، …)
                $existingCache = strtolower((string) $response->headers->get('Cache-Control', ''));
                $allowsPublicCache = str_contains($existingCache, 'public');
                if (! $allowsPublicCache) {
                    $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
                    $response->headers->set('Pragma', 'no-cache');
                    $response->headers->set('Expires', '0');
                }
            } elseif ($request->user()) {
                // إنتاج: منع كاش HTML للمستخدم المسجّل — يمنع shell قديم يشير لـ JS من build سابق (شاشة بيضاء + أخطاء chunk)
                $ct = (string) $response->headers->get('Content-Type', '');
                if ($ct === '' || str_contains(strtolower($ct), 'text/html')) {
                    $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
                }
            }
            // ضمان ألا نمرّر استجابة فارغة من مسار Inertia (إصلاح جذري — لا اعتماد على middleware عام)
            $status = $response->getStatusCode();
            // 3xx و409 جسمها فارغ بطبيعتها: 409 = بروتوكول Inertia لاختلاف إصدار الصفحة بعد نشر build
            // (يحمل X-Inertia-Location فقط) — استبداله بصفحة «خطأ في العرض» كان يكسر إعادة التحميل التلقائي.
            $emptyBodyIsProtocol = $status === 409 || ($status >= 300 && $status < 400);
            // HEAD: المتصفحات والـ health checks تتوقع جسمًا فارغًا — getContent() يكون '' رغم أن GET لنفس المسار سليم
            if ($status !== 204 && ! $emptyBodyIsProtocol && ! $request->isMethod('HEAD') && ! in_array($request->path(), ['ping', 'broadcasting/auth'], true)) {
                // تحميل ملفات / تدفق: getContent() قد يكون فارغاً رغم أن الاستجابة صحيحة
                if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
                    return $response;
                }
                // لا تُطبَّق حماية «الجسم الفارغ» على JSON/API — كانت تُحوّل GET /notifications?per_page=20 إلى 500 HTML
                // (JsonResponse / تسلسل Symfony قد يعيد ‎getContent()‎ فارغاً مؤقتاً أو يؤخّر Content-Type) فينكسر الـ fetch والواجهة بالكامل.
                if ($response instanceof JsonResponse) {
                    return $response;
                }
                $respCt = strtolower((string) $response->headers->get('Content-Type', ''));
                if (str_contains($respCt, 'application/json') || str_contains($respCt, 'application/vnd.api+json')) {
                    return $response;
                }
                $content = $response->getContent();
                if ($content === false || $content === '' || $content === null) {
                    \Illuminate\Support\Facades\Log::channel('single')->error('HandleInertiaRequests: empty response prevented', [
                        'path' => $request->path(),
                        'route' => $request->route()?->getName(),
                    ]);

                    return response(
                        '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>خطأ في العرض</title></head><body><h1>خطأ في العرض</h1><p>لم يُولّد المحتوى. <a href="/">العودة للرئيسية</a></p></body></html>',
                        $status >= 400 ? $status : 500
                    )->header('Content-Type', 'text/html; charset=utf-8');
                }
            }
        }

        return $response;
    }

    /**
     * Determines the current asset version.
     * - مع Vite HMR (ملف hot): "dev" حتى لا تتكرر 409 أثناء التطوير.
     * - مع build ثابت (manifest): hash الملف حتى يُحدَّث الإصدار بعد كل npm run build
     *   ويُجبر Inertia على إعادة التحميل بدل محاولة تحميل chunks قديمة (404 / Failed to fetch module).
     * - بدون manifest: "dev" على localhost أو debug كحل أخير.
     */
    public function version(Request $request): ?string
    {
        if (app()->environment('testing')) {
            return 'test';
        }

        try {
            $hotPath = public_path('hot');
            if (is_file($hotPath)) {
                return 'dev';
            }
            $manifestPath = public_path('build/manifest.json');
            if (is_file($manifestPath)) {
                $hash = @md5_file($manifestPath);

                return $hash ?: parent::version($request);
            }
        } catch (\Throwable $e) {
            // لا نرمي أبداً — تجنب 500 عند صلاحيات أو مسار خاطئ
        }

        $host = strtolower((string) $request->getHost());
        if (in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || config('app.debug')) {
            return 'dev';
        }

        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        try {
            return [...$this->shareSafe($request), ...$this->tenantModules(), 'subscription_notice' => fn () => $this->subscriptionNotice($request),
                'finance_branches' => fn () => $request->user() && $request->is('finance', 'finance/*') ? \App\Support\FinanceBranch::picker($request) : null,
                'bank_account_options' => fn () => $request->user() ? \App\Services\Finance\BankAccountChoice::options() : []];
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::channel('single')->warning('HandleInertiaRequests::share failed', [
                'message' => $e->getMessage(),
                'url' => $request->fullUrl(),
            ]);

            return [...$this->shareFallback($request), ...$this->tenantModules()];
        }
    }

    /** الموديولات المتاحة للمستأجر؛ لا شيء في نسخة الشركة الواحدة. */
    private function tenantModules(): array
    {
        return Tenancy::current() === null ? [] : ['tenant_modules' => [
            'paths' => Tenancy::pathRules(),
            'denied' => array_values(array_filter(PermissionRegistryService::allRegistrySlugs(), Tenancy::deniesPermission(...))),
        ]];
    }

    /** تنبيه قرب انتهاء اشتراك المستأجر، لمديري الشركة فقط. */
    private function subscriptionNotice(Request $request): ?array
    {
        $daysLeft = Tenancy::current()?->daysLeft();
        $user = $request->user();
        if ($daysLeft === null || ! $user instanceof User || ! $user->isSuperAdminOrAdmin()) {
            return null;
        }
        $settings = app(PlatformSettings::class);
        if (! $settings->get('notify_tenants') || $daysLeft > $settings->get('warn_days')) {
            return null;
        }

        return [
            'ends_at' => Tenancy::current()->ends_at->toDateString(),
            'days_left' => $daysLeft,
            'grace_left' => max(0, $daysLeft + $settings->get('grace_days')),
            'contact' => $settings->contactLine(),
        ];
    }

    /**
     * قيم افتراضية آمنة عند فشل share (جلسة تالفة، كاش، إلخ) — لا 500.
     */
    private function shareFallback(Request $request): array
    {
        $parent = [];
        try {
            $parent = parent::share($request);
        } catch (\Throwable $e) {
            $parent = [];
        }
        $fallbackAuthUser = null;
        try {
            $u = $request->user();
            if ($u instanceof User) {
                $fallbackAuthUser = $this->getCachedAuthUser($u);
            }
        } catch (\Throwable $e) {
            Log::channel('single')->warning('HandleInertiaRequests::shareFallback auth payload failed', [
                'message' => $e->getMessage(),
            ]);
        }

        $out = [
            ...$parent,
            'auth' => ['user' => $fallbackAuthUser],
            'notifications' => ['notifications' => [], 'unread_count' => 0],
            'appName' => (function () {
                try {
                    return branding()->displayName();
                } catch (\Throwable) {
                    return 'Default Company';
                }
            })(),
            'branding' => (function () {
                try {
                    return branding()->toFrontend();
                } catch (\Throwable) {
                    return [
                        'displayName' => 'Default Company',
                        'displayNameAr' => 'Default Company',
                        'shortName' => 'Company',
                        'logoLightUrl' => asset('branding/default-logo.svg'),
                        'logoDarkUrl' => asset('branding/default-logo.svg'),
                        'faviconUrl' => asset('branding/default-favicon.svg'),
                        'colors' => [
                            'primary_color' => '#1180ee',
                            'secondary_color' => '#0B2A6F',
                            'accent_color' => '#4AA3DF',
                        ],
                        'websiteTitle' => 'Default Company',
                        'websiteDescription' => '',
                        'exportPrefix' => 'EXPORT',
                        'mobileAppName' => 'Default Company',
                        'releaseVersion' => 'v1.5.0',
                        'domain' => null,
                    ];
                }
            })(),
            'locale' => app()->getLocale(),
            'seo' => [
                'site_name' => (function () {
                    try {
                        return branding()->websiteTitle();
                    } catch (\Throwable) {
                        return 'Default Company';
                    }
                })(),
                'default_description' => (function () {
                    try {
                        return branding()->websiteDescription() ?: config('seo.default_description', '');
                    } catch (\Throwable) {
                        return config('seo.default_description', '');
                    }
                })(),
                'default_keywords' => config('seo.default_keywords', ''),
            ],
            'csrf_token' => '',
            'flash' => [
                'success' => null,
                'error' => null,
                'errors' => [],
                'export_feedback' => null,
                'export_dialog_title' => null,
                'portal_credentials' => null,
                'attendance_checkout_celebration' => null,
            ],
            'attendance_today_snapshot' => null,
            'adaptive_ux' => [
                'enabled' => false,
                'context' => 'regular',
                'shortcuts' => [],
                'recent_paths' => [],
                'suggestions' => [],
                'friction' => [],
                'ui_mode' => 'standard',
                'role' => '',
            ],
            'footer_contact_infos' => [],
            'blog_section' => $this->sharedBlogSectionLabelPayload(),
        ];

        try {
            $this->logInertiaAuthStateIfEnabled($request, $request->user(), $fallbackAuthUser);
        } catch (\Throwable) {
        }

        return $out;
    }

    private function isWebLoginPasswordPost(Request $request): bool
    {
        return $request->isMethod('POST') && trim($request->path(), '/') === 'login';
    }

    /**
     * مسار تسجيل الدخول الساخن: نفس الحد الأدنى الآمن من shareFallback دون استدعاء دوال مفقودة.
     */
    private function shareMinimalWebLoginPost(Request $request): array
    {
        return $this->shareFallback($request);
    }

    private function shareSafe(Request $request): array
    {
        // Web login submit returns a redirect (302/303) in the success path; Fortify failure path typically redirects
        // back to GET /login. Skip heavy Inertia shared props (footer DB/cache, UX payloads) on this hot path to reduce
        // queueing under concurrent logins — same pattern as load-test login_duration measuring POST /login only.
        if ($this->isWebLoginPasswordPost($request)) {
            return $this->shareMinimalWebLoginPost($request);
        }

        try {
            $user = $request->user();
        } catch (\Throwable $e) {
            $user = null;
        }
        $authUser = null;
        if ($user instanceof User) {
            $authUser = $this->getCachedAuthUser($user);
        }
        $notificationsPayload = ['notifications' => [], 'unread_count' => 0];
        if ($user) {
            try {
                $notificationsPayload = $this->getCachedNotificationsPayload($user);
            } catch (\Throwable $e) {
                $notificationsPayload = ['notifications' => [], 'unread_count' => 0];
            }
        }

        // قيم ثابتة للـ flash حتى لا يصل للفرونت كدوال (يسبب TypeError)
        $errorsBag = $request->session()->get('errors');
        // flash.error فقط من session('error') — لا نضع أول خطأ تحقق هنا (كان يُكرر مع props.errors + FlashToast + GlobalFlashError)
        $flashError = $request->session()->get('error');
        $flashErrors = $errorsBag ? $errorsBag->getBag('default')->getMessages() : [];
        // دمج أخطاء حزمة updatePassword (من Fortify) لظهورها في نموذج تغيير كلمة المرور
        if ($errorsBag && $errorsBag->hasBag('updatePassword')) {
            $flashErrors = array_merge($flashErrors, $errorsBag->getBag('updatePassword')->getMessages());
        }

        $degraded = app(LoadAwareness::class)->shouldSkipHeavyOperations();

        $shared = [
            ...parent::share($request),
            'auth' => [
                'user' => $authUser,
            ],
            'notifications' => $notificationsPayload,
            'appName' => (function () {
                try {
                    return branding()->displayName();
                } catch (\Throwable) {
                    return (string) 'Default Company';
                }
            })(),
            'branding' => (function () {
                try {
                    return branding()->toFrontend();
                } catch (\Throwable) {
                    return null;
                }
            })() ?? [
                'displayName' => (string) 'Default Company',
                'displayNameAr' => (string) 'Default Company',
                'shortName' => 'Company',
                'logoLightUrl' => asset('branding/default-logo.svg'),
                'logoDarkUrl' => asset('branding/default-logo.svg'),
                'faviconUrl' => asset('branding/default-favicon.svg'),
                'colors' => [
                    'primary_color' => '#1180ee',
                    'secondary_color' => '#0B2A6F',
                    'accent_color' => '#4AA3DF',
                ],
                'websiteTitle' => (string) 'Default Company',
                'websiteDescription' => (string) config('seo.default_description', ''),
                'exportPrefix' => 'EXPORT',
                'mobileAppName' => (string) 'Default Company',
                'releaseVersion' => 'v1.5.0',
                'domain' => null,
            ],
            'locale' => app()->getLocale(),
            'seo' => [
                'site_name' => (function () {
                    try {
                        return branding()->websiteTitle();
                    } catch (\Throwable) {
                        return 'Default Company';
                    }
                })(),
                'default_description' => (function () {
                    try {
                        return branding()->websiteDescription() ?: config('seo.default_description');
                    } catch (\Throwable) {
                        return config('seo.default_description');
                    }
                })(),
                'default_keywords' => config('seo.default_keywords'),
            ],
            'csrf_token' => csrf_token(),
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $flashError,
                'warning' => $request->session()->get('warning'),
                'errors' => $flashErrors,
                'export_feedback' => $request->session()->get('export_feedback'),
                'export_dialog_title' => $request->session()->get('export_dialog_title'),
                'portal_credentials' => $request->session()->get('portal_credentials'),
                'import_result' => $request->session()->get('import_result'),
                'attendance_checkout_celebration' => $request->session()->get('attendance_checkout_celebration'),
            ],
            'attendance_today_snapshot' => $degraded ? null : $this->buildAttendanceTodaySnapshot($request, $user),
            'adaptive_ux' => $degraded
                ? AdaptiveUxService::emptyPayload()
                : app(AdaptiveUxService::class)->buildPayload($user instanceof User ? $user : null),
            'footer_contact_infos' => $this->getCachedFooterContactInfos(),
            'blog_section' => $this->sharedBlogSectionLabelPayload(),
        ];

        $this->logInertiaAuthStateIfEnabled($request, $user, $authUser);

        return $shared;
    }

    /**
     * عنوان قسم المقالات في الواجهة العامة — يُعرض في السايدبار ويُحدَّث مع إعدادات القسم.
     *
     * @return array{section_label: string}
     */
    private function sharedBlogSectionLabelPayload(): array
    {
        try {
            if (! Schema::hasTable('blog_section_settings')) {
                return ['section_label' => 'مقالات الموقع'];
            }
            $label = BlogSectionSetting::query()->whereKey(1)->value('section_label');
            if ($label === null || trim((string) $label) === '') {
                return ['section_label' => 'مقالات الموقع'];
            }

            return ['section_label' => trim((string) $label)];
        } catch (\Throwable) {
            return ['section_label' => 'مقالات الموقع'];
        }
    }

    /**
     * @param  array<string, mixed>|null  $authUser
     */
    private function logInertiaAuthStateIfEnabled(Request $request, mixed $user, ?array $authUser): void
    {
        if (! config('inertia.log_auth_share', false)) {
            return;
        }
        $isSuper = false;
        if ($user instanceof User) {
            try {
                $isSuper = $user->isSuperAdmin();
            } catch (\Throwable) {
            }
        }
        Log::channel('single')->info('INERTIA FINAL STATE', [
            'path' => $request->path(),
            'user_exists' => $user instanceof User,
            'auth_payload_has_id' => is_array($authUser) && isset($authUser['id']),
            'is_super_admin' => $isSuper,
        ]);
    }

    /**
     * Cached, lightweight payload for public footer contacts.
     *
     * @return array<int, array{id:int,type:string,label:?string,value:string,value_extra:?string}>
     */
    private function getCachedFooterContactInfos(): array
    {
        try {
            if (! Schema::hasTable('site_contact_infos')) {
                return [];
            }
        } catch (\Throwable $e) {
            return [];
        }

        $ttl = (int) config('cache.ttl.footer_contact_infos', 600);
        if ($ttl <= 0) {
            $ttl = 600;
        }

        return Cache::remember('footer_contact_infos_payload', $ttl, static function (): array {
            try {
                $columns = ['id', 'type', 'label', 'value', 'value_extra'];
                foreach (['slug', 'locality', 'governorate', 'telephone'] as $col) {
                    if (Schema::hasColumn('site_contact_infos', $col)) {
                        $columns[] = $col;
                    }
                }

                return SiteContactInfo::query()
                    ->active()
                    ->ordered()
                    ->get($columns)
                    ->map(static fn (SiteContactInfo $item): array => [
                        'id' => (int) $item->id,
                        'type' => (string) $item->type,
                        'label' => $item->label,
                        'value' => (string) $item->value,
                        'value_extra' => $item->value_extra,
                        'slug' => $item->slug ?? null,
                        'locality' => $item->locality ?? null,
                        'governorate' => $item->governorate ?? null,
                        'telephone' => $item->telephone ?? null,
                    ])
                    ->all();
            } catch (\Throwable $e) {
                return [];
            }
        });
    }

    public static function forgetFooterContactInfosCache(): void
    {
        Cache::forget('footer_contact_infos_payload');
    }

    /**
     * ملخص حضور اليوم للموظف (للشريط ونافذة الخروج) — بدون صلاحية عرض كل السجلات.
     *
     * @return array<string, mixed>|null
     */
    private function buildAttendanceTodaySnapshot(Request $request, ?\Illuminate\Contracts\Auth\Authenticatable $user): ?array
    {
        if (! $user instanceof User) {
            return null;
        }
        try {
            if (! Schema::hasTable('attendance_logs')) {
                return null;
            }
            $can = $user->hasPermission('hr.attendance.checkin') || $user->hasPermission('hr.attendance.create');
            if (! $can) {
                return null;
            }
            $today = Carbon::today()->toDateString();
            $logs = AttendanceLog::query()
                ->where('user_id', $user->id)
                ->whereDate('date', $today)
                ->orderBy('check_in_at')
                ->get(['id', 'check_in_at', 'check_out_at', 'date']);

            $request->attributes->set(CacheKeyRegistry::requestScopedAttendanceLogsTodayAttribute(), $logs);

            if ($logs->isEmpty()) {
                return [
                    'first_check_in_at' => null,
                    'last_check_out_at' => null,
                    'total_worked_seconds' => 0,
                    'has_open_session' => false,
                    'open_session_since' => null,
                    'segments' => [],
                ];
            }

            $segments = [];
            $totalWorkedSeconds = 0;
            $openSince = null;
            $nowTs = time();

            foreach ($logs as $log) {
                if ($log->check_in_at === null) {
                    continue;
                }
                $start = $log->check_in_at->getTimestamp();
                if ($log->check_out_at) {
                    $end = $log->check_out_at->getTimestamp();
                    $dur = max(0, $end - $start);
                    $totalWorkedSeconds += $dur;
                    $segments[] = [
                        'check_in_at' => $log->check_in_at->toIso8601String(),
                        'check_out_at' => $log->check_out_at->toIso8601String(),
                        'duration_seconds' => $dur,
                    ];
                } else {
                    $dur = max(0, $nowTs - $start);
                    $totalWorkedSeconds += $dur;
                    $openSince = $log->check_in_at->toIso8601String();
                    $segments[] = [
                        'check_in_at' => $log->check_in_at->toIso8601String(),
                        'check_out_at' => null,
                        'duration_seconds' => $dur,
                    ];
                }
            }

            $firstIn = $logs->first(fn ($l) => $l->check_in_at !== null)?->check_in_at?->toIso8601String();
            $lastClosed = $logs->filter(fn ($l) => $l->check_out_at !== null)->last();
            $lastOut = $lastClosed?->check_out_at?->toIso8601String();

            return [
                'first_check_in_at' => $firstIn,
                'last_check_out_at' => $lastOut,
                'total_worked_seconds' => $totalWorkedSeconds,
                'has_open_session' => $openSince !== null,
                'open_session_since' => $openSince,
                'segments' => $segments,
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * أقل payload آمن عند فشل getProfileData / الكاش — لا يُرجع null للمستخدم المسجّل.
     *
     * @return array<string, mixed>
     */
    private function minimalAuthUserPayload(User $user): array
    {
        $isSuper = false;
        try {
            $isSuper = $user->isSuperAdmin();
        } catch (\Throwable $e) {
        }

        $permissions = [];
        try {
            $permissions = $user->getPermissionSlugs();
        } catch (\Throwable $e) {
            if ($isSuper) {
                try {
                    $permissions = Permission::query()
                        ->inSubscription()
                        ->where('is_active', true)
                        ->orderBy('slug')
                        ->pluck('slug')
                        ->values()
                        ->all();
                } catch (\Throwable $e2) {
                    $permissions = [];
                }
            }
        }

        $fullUiAccess = $isSuper;
        if (! $fullUiAccess) {
            try {
                $fullUiAccess = $user->hasFullUiAccess();
            } catch (\Throwable $e) {
                $fullUiAccess = false;
            }
        }

        $defaultHome = '/dashboard';
        try {
            $defaultHome = $user->defaultHomePath();
        } catch (\Throwable) {
        }

        $payload = [
            'id' => $user->id,
            'name' => (string) ($user->name ?? ''),
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => (string) ($user->email ?? ''),
            'role' => $isSuper ? 'superadmin' : (string) ($user->role ?? ''),
            'is_superadmin' => $isSuper,
            'isSuperAdmin' => $isSuper,
            'full_ui_access' => $fullUiAccess,
            'phone' => $user->phone,
            'profile_picture' => $user->profile_picture,
            'status' => $user->status,
            'is_online' => false,
            'notify_project_chat' => (bool) ($user->notify_project_chat ?? true),
            'notification_preferences' => is_array($user->notification_preferences) ? $user->notification_preferences : [],
            'permissions' => $permissions,
            'has_assigned_custodies' => false,
            'default_home_path' => $defaultHome,
        ];
        try {
            $payload['show_roadmap_nav'] = $user->shouldShowRoadmapNavLink();
        } catch (\Throwable $e) {
            $payload['show_roadmap_nav'] = true;
        }

        if (($user->role ?? '') === 'client') {
            try {
                $payload['client_id'] = $user->resolveLinkedClientId();
            } catch (\Throwable $e) {
                $payload['client_id'] = null;
            }
        }

        return $payload;
    }

    /**
     * بيانات المستخدم للـ navbar و الصفحات (مع كاش تلقائي لكل يوزر).
     * السوبر أدمن: بدون كاش حتى يظهر له دائماً صلاحيات الإضافة/التعديل/الحذف فوراً.
     */
    private function getCachedAuthUser($user): array
    {
        if (! $user instanceof User) {
            return [];
        }

        try {
            return $this->resolveCachedAuthUserPayload($user);
        } catch (\Throwable $e) {
            Log::channel('single')->warning('HandleInertiaRequests: getCachedAuthUser degraded to minimal payload', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);

            try {
                return $this->minimalAuthUserPayload($user);
            } catch (\Throwable $e2) {
                Log::channel('single')->error('HandleInertiaRequests: minimalAuthUserPayload failed', [
                    'user_id' => $user->id,
                    'message' => $e2->getMessage(),
                ]);

                return [
                    'id' => $user->id,
                    'name' => (string) ($user->name ?? ''),
                    'email' => (string) ($user->email ?? ''),
                    'role' => (string) ($user->getRawOriginal('role') ?? $user->role ?? ''),
                    'is_superadmin' => false,
                    'isSuperAdmin' => false,
                    'full_ui_access' => false,
                    'permissions' => [],
                    'has_assigned_custodies' => false,
                    'show_roadmap_nav' => true,
                    'default_home_path' => '/dashboard',
                ];
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveCachedAuthUserPayload(User $user): array
    {
        $buildPayload = function () use ($user) {
            $payload = $user->getProfileData();
            try {
                $payload['permissions'] = $user->getPermissionSlugs();
            } catch (\Throwable $e) {
                Log::channel('single')->warning('HandleInertiaRequests: getPermissionSlugs failed', ['user_id' => $user->id, 'message' => $e->getMessage()]);
                // إنتاج: فشل Redis/DB لا يجب أن يُفرغ صلاحيات السوبر أدمن في الواجهة (CASL / القوائم).
                if ($user->isSuperAdmin()) {
                    try {
                        $payload['permissions'] = Permission::query()
                        ->inSubscription()
                            ->where('is_active', true)
                            ->orderBy('slug')
                            ->pluck('slug')
                            ->values()
                            ->all();
                    } catch (\Throwable $e2) {
                        $payload['permissions'] = [];
                    }
                } else {
                    $payload['permissions'] = [];
                }
            }
            $payload['role'] = (string) ($payload['role'] ?? '');
            try {
                $payload['has_assigned_custodies'] = $user->custodies()
                    ->whereNotIn('status', [Custody::STATUS_REJECTED])
                    ->exists();
            } catch (\Throwable $e) {
                $payload['has_assigned_custodies'] = false;
            }
            $payload['has_team'] = (bool) rescue(fn () => $user->hasTeam(), false);
            try {
                $payload['show_roadmap_nav'] = $user->shouldShowRoadmapNavLink();
            } catch (\Throwable $e) {
                $payload['show_roadmap_nav'] = true;
            }

            return $payload;
        };

        if ($user->isSuperAdmin()) {
            return $buildPayload();
        }

        $cacheKey = CacheKeyRegistry::authUser($user->id);
        $ttl = config('cache.ttl.auth_user', CacheKeyRegistry::TTL_AUTH_USER);

        try {
            return Cache::remember($cacheKey, $ttl, $buildPayload);
        } catch (\Throwable $e) {
            Log::channel('single')->warning('HandleInertiaRequests: auth user cache unavailable', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);

            return $buildPayload();
        }
    }

    /**
     * إبطال كاش المستخدم المشترك (يُستدعى عند تحديث المستخدم أو الصلاحيات).
     */
    public static function forgetAuthUserCache(int $userId): void
    {
        Cache::forget(CacheKeyRegistry::authUser($userId));
        AdaptiveUxService::forgetCache($userId);
    }

    /**
     * إبطال كاش auth لجميع المستخدمين — يُستدعى بعد تغيير الصلاحيات/الأدوار حتى يظهر التحديث فوراً.
     */
    public static function forgetAllAuthUserCaches(): void
    {
        try {
            if (! Schema::hasTable('users')) {
                return;
            }
            $ids = User::pluck('id');
            foreach ($ids as $id) {
                self::forgetAuthUserCache($id);
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * إبطال كل كاشات المستخدم (auth + إشعارات) في مكان واحد — مفيد بعد أي تعديل على المستخدم.
     */
    public static function forgetAllUserCaches(int $userId): void
    {
        self::forgetAuthUserCache($userId);
        self::forgetNotificationsCache($userId);
    }

    /**
     * كاش الإشعارات للـ navbar (تُستدعى من كل طلب؛ تُبطّل عند قراءة الإشعارات).
     * بدون صلاحية العرض: لا استعلامات ولا كاش — يوفر قاعدة البيانات والـ VPS.
     */
    private function getCachedNotificationsPayload($user): array
    {
        try {
            if (! $user->can('notifications.view')) {
                return ['notifications' => [], 'unread_count' => 0];
            }
        } catch (\Throwable $e) {
            return ['notifications' => [], 'unread_count' => 0];
        }
        try {
            if (! Schema::hasTable('notifications')) {
                return ['notifications' => [], 'unread_count' => 0];
            }
        } catch (\Throwable $e) {
            return ['notifications' => [], 'unread_count' => 0];
        }
        $cacheKey = CacheKeyRegistry::notifications($user->id);
        $ttl = config('cache.ttl.notifications', CacheKeyRegistry::TTL_NOTIFICATIONS);

        $build = function () use ($user) {
            try {
                $recent = $user->notifications()
                    ->select(['id', 'data', 'read_at', 'created_at'])
                    ->orderByDesc('created_at')
                    ->limit(15)
                    ->get();
                $list = [];
                foreach ($recent as $n) {
                    try {
                        $data = $n->data ?? null;
                        if (is_string($data)) {
                            $data = json_decode($data, true) ?: [];
                        }
                        if (! is_array($data)) {
                            $data = [];
                        }
                        $createdAt = $n->created_at ?? null;
                        $safe = NotificationPayloadSanitizer::fromStoredArray($data);
                        $list[] = [
                            'id' => $n->id,
                            'type' => $safe['type'],
                            'title' => $safe['title'],
                            'message' => $safe['message'],
                            'action_url' => $safe['action_url'],
                            'action_label' => $safe['action_label'],
                            'meta' => $safe['meta'],
                            'priority' => $safe['priority'],
                            'icon' => $safe['icon'],
                            'read' => $n->read_at !== null,
                            'read_at' => $n->read_at ? system_datetime($n->read_at) : null,
                            'created_at' => $createdAt ? system_datetime($createdAt) : null,
                            'time_ago' => $createdAt ? $createdAt->diffForHumans() : '',
                        ];
                    } catch (\Throwable $e) {
                        continue;
                    }
                }
                $unreadCount = 0;
                try {
                    $unreadCount = $user->unreadNotifications()->count();
                } catch (\Throwable $e) {
                }

                return ['notifications' => $list, 'unread_count' => $unreadCount];
            } catch (\Throwable $e) {
                return ['notifications' => [], 'unread_count' => 0];
            }
        };

        try {
            return Cache::remember($cacheKey, $ttl, $build);
        } catch (\Throwable $e) {
            Log::channel('single')->warning('HandleInertiaRequests: notifications cache unavailable', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);

            return $build();
        }
    }

    /**
     * إبطال كاش الإشعارات (يُستدعى عند قراءة إشعار أو قراءة الكل).
     */
    public static function forgetNotificationsCache(int $userId): void
    {
        Cache::forget(CacheKeyRegistry::notifications($userId));
        foreach ([10, 15, 20, 25, 30, 50, 100] as $perPage) {
            Cache::forget(CacheKeyRegistry::notificationsPanelJson($userId, $perPage));
        }
    }
}
