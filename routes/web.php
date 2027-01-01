<?php

use App\Http\Controllers\Auth\ForgotPasswordAdminRequestController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\CustodyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HR\AppreciationController;
use App\Http\Controllers\HR\AttendanceController;
use App\Http\Controllers\HR\AwardTypeController;
use App\Http\Controllers\HR\DepartmentController;
use App\Http\Controllers\HR\DesignationController;
use App\Http\Controllers\HR\EmployeeController;
use App\Http\Controllers\HR\EmployeeDocumentController;
use App\Http\Controllers\HR\FileController;
use App\Http\Controllers\HR\HRController;
use App\Http\Controllers\HR\LeaveController;
use App\Http\Controllers\HR\PermissionRequestController;
use App\Http\Controllers\HR\SalaryAdvanceRequestController;
use App\Http\Controllers\HR\SalaryController;
use App\Http\Controllers\HR\ShiftController;
use App\Http\Controllers\HR\ShortLeaveRequestController;
use App\Http\Controllers\HR\UserAccessController;
use App\Http\Controllers\KPIController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\WebPushSubscriptionController;
use App\Http\Controllers\Work\ContractController;
use App\Http\Controllers\Work\ProjectChatController;
use App\Http\Controllers\Work\ProjectController;
use App\Http\Controllers\Work\RoadmapController;
use App\Http\Controllers\Work\RoadmapPhaseController;
use App\Http\Controllers\Work\RoadmapTaskController;
use App\Http\Controllers\Work\TaskController;
use App\Http\Controllers\Work\TimesheetController;
use App\Services\Auth\LoginAsAdminService;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\ConfirmablePasswordController;
use Laravel\Fortify\Http\Controllers\ConfirmedPasswordStatusController;
use Laravel\Fortify\Http\Controllers\ConfirmedTwoFactorAuthenticationController;
use Laravel\Fortify\Http\Controllers\NewPasswordController;
use Laravel\Fortify\Http\Controllers\RecoveryCodeController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticationController;
use Laravel\Fortify\Http\Controllers\TwoFactorQrCodeController;
use Laravel\Fortify\Http\Controllers\TwoFactorSecretKeyController;

// Debug: confirm backend returns non-empty response. Remove after blank-page fix verified.
Route::get('/ok', fn () => response('OK', 200)->header('Content-Type', 'text/plain'))->name('ok');
// Frontend test: plain HTML — if this renders but / does not, problem is 100% frontend (JS/Vite/Inertia)
Route::get('/frontend-test', fn () => response('<h1>WORKING</h1>', 200)->header('Content-Type', 'text/html; charset=utf-8'))->name('frontend-test');
// نقطة فحص اتصال خفيفة لـ networkStore — تقلل احتمال 500 عند HEAD
Route::get('/signed/project-attachments/{attachment}', [\App\Http\Controllers\SignedProjectAttachmentController::class, 'show'])
    ->name('signed.project.attachment');

Route::get('/ping', fn () => response('', 200)->header('Cache-Control', 'no-store'))->name('ping');
Route::match(['head'], '/ping', fn () => response('', 200)->header('Cache-Control', 'no-store'));
Route::get('/branding/manifest.webmanifest', \App\Http\Controllers\BrandingWebManifestController::class)
    ->name('branding.manifest');

// Health (resilience): no auth; no session/Redis — Phase 2: skip session for hot endpoints
Route::withoutMiddleware([
    StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
])->group(function () {
    Route::get('/health', [\App\Http\Controllers\HealthCheckController::class, 'index'])->name('health');
    Route::get('/health/db', [\App\Http\Controllers\HealthCheckController::class, 'db'])->name('health.db');
    Route::get('/health/cache', [\App\Http\Controllers\HealthCheckController::class, 'cache'])->name('health.cache');
});

// SEO: sitemap and robots (public, no auth)
Route::get('/sitemap.xml', [\App\Http\Controllers\SitemapController::class, '__invoke'])->name('sitemap');
Route::get('/robots.txt', [\App\Http\Controllers\RobotsTxtController::class, '__invoke'])->name('robots');

// Public marketing: خدمات الموقع (فهرس + صفحة لكل خدمة من site_services)
Route::middleware(['ensure.user.active'])->group(function () {
    Route::get('/services', [\App\Http\Controllers\PublicSiteServiceController::class, 'index'])->name('public.services.index');
    Route::get('/services/{slug}', [\App\Http\Controllers\PublicSiteServiceController::class, 'show'])
        ->where('slug', '[a-z0-9][a-z0-9\-]{0,118}')
        ->name('public.services.show');

    Route::get('/locations', [\App\Http\Controllers\PublicLocationController::class, 'index'])->name('public.locations.index');
    Route::get('/locations/{slug}', [\App\Http\Controllers\PublicLocationController::class, 'show'])
        ->where('slug', '[a-z0-9][a-z0-9\-]{0,80}')
        ->name('public.locations.show');
    Route::get('/locations/{locationSlug}/{serviceSlug}', [\App\Http\Controllers\PublicLocationController::class, 'showService'])
        ->where(['locationSlug' => '[a-z0-9][a-z0-9\-]{0,80}', 'serviceSlug' => '[a-z0-9][a-z0-9\-]{0,118}'])
        ->name('public.locations.service');

    Route::get('/resources', [\App\Http\Controllers\PublicResourceArticleController::class, 'index'])->name('public.resources.index');
    Route::get('/resources/{slug}', [\App\Http\Controllers\PublicResourceArticleController::class, 'show'])
        ->where('slug', '[a-z0-9][a-z0-9\-]{0,158}')
        ->name('public.resources.show');
    Route::post('/resources/{slug}/register', [\App\Http\Controllers\ArticleLeadController::class, 'store'])
        ->where('slug', '[a-z0-9][a-z0-9\-]{0,158}')
        ->name('public.resources.register')
        ->middleware('throttle:10,1');
});

// تحميل تصدير مجدول: بدون auth — التوكن السري في الكاش هو الحماية (يجنّب صفحة اللوجين عند انتهاء الجلسة أو فتح الرابط من سياق آخر)
Route::middleware(['throttle:120,1'])->group(function () {
    Route::get('/exports/download/{token}', [App\Http\Controllers\ExportDownloadController::class, '__invoke'])
        ->where('token', '[A-Za-z0-9]+')
        ->name('exports.download');
});

// Root: الصفحة العامة (لاندينغ) لكل الزوار — بما فيهم المستخدمون المسجّلون (يمكنهم تصفّح الموقع الخارجي ثم الرجوع للوحة من الشريط).
// حساب معطّل: ensure.user.active يقطع الجلسة وفق منطق الـ middleware.
// إعادة توجيه بدون كاش لتفادي وكلاء/متصفح يخزنون 302 خاطئ على الدومين العام.
Route::middleware(['ensure.user.active'])->get('/', function () {
    try {
        $contactInfos = [];
        $services = [];
        $trustHeading = 'يثق بنا شركات ومؤسسات رائدة';
        $trustedPartners = [];
        $landingResourceArticles = [];
        $landingArticlesSectionLabel = 'المقالات';
        $landingArticlesSectionDescription = null;
        $landingStatsSection = null;
        $landingStatsItems = [];
        $landingStatsFromCms = false;
        $landingStatsTableHasRows = false;
        $landingFooter = null;
        $landingAboutSection = null;
        $landingFeatureItems = [];
        $landingProcessSteps = [];
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('site_contact_infos')) {
                $contactInfos = \App\Models\SiteContactInfo::active()->ordered()->get()->toArray();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('site_services')) {
                $services = \App\Models\SiteService::active()->ordered()->get()->toArray();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('landing_trust_settings')) {
                $trustHeading = \App\Models\LandingTrustSetting::query()->orderBy('id')->value('heading') ?? $trustHeading;
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('landing_trusted_partners')) {
                $hasLogoPath = \Illuminate\Support\Facades\Schema::hasColumn('landing_trusted_partners', 'logo_path');
                $hasShowName = \Illuminate\Support\Facades\Schema::hasColumn('landing_trusted_partners', 'show_name');
                $selectCols = $hasLogoPath ? ['id', 'name', 'icon', 'logo_path'] : ['id', 'name', 'icon'];
                if ($hasShowName) {
                    $selectCols[] = 'show_name';
                }
                $trustedPartners = \App\Models\LandingTrustedPartner::active()->ordered()->get($selectCols)->map(fn ($p) => [
                    'id' => (int) $p->id,
                    'name' => $p->name,
                    'show_name' => $hasShowName ? (bool) ($p->show_name ?? true) : true,
                    'icon' => $p->icon ?: 'tabler-building',
                    'logo_url' => $hasLogoPath && $p->logo_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($p->logo_path) : null,
                ])->values()->all();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('resource_articles')) {
                if (\Illuminate\Support\Facades\Schema::hasTable('blog_section_settings')) {
                    $bs = \App\Models\BlogSectionSetting::query()->orderBy('id')->first();
                    if ($bs !== null) {
                        $landingArticlesSectionLabel = $bs->section_label ?: $landingArticlesSectionLabel;
                        $landingArticlesSectionDescription = $bs->section_description;
                    }
                }
                $select = ['id', 'title', 'slug', 'meta_description', 'published_at', 'cover_image'];
                foreach (['category', 'tags', 'is_free', 'price', 'price_currency', 'price_label'] as $col) {
                    if (\Illuminate\Support\Facades\Schema::hasColumn('resource_articles', $col)) {
                        $select[] = $col;
                    }
                }
                $landingResourceArticles = \App\Models\ResourceArticle::query()
                    ->published()
                    ->orderByDesc('published_at')
                    ->orderByDesc('id')
                    ->limit(3)
                    ->get($select)
                    ->map(fn (\App\Models\ResourceArticle $a) => array_merge($a->toArray(), [
                        'cover_image_url' => $a->cover_image_url,
                        'formatted_price' => $a->formatted_price,
                    ]))
                    ->values()
                    ->all();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('landing_stat_section_settings')) {
                \App\Models\LandingStatSectionSetting::instance();
                $ls = \App\Models\LandingStatSectionSetting::query()->orderBy('id')->first();
                if ($ls !== null) {
                    $tb = $ls->trust_bar_items;
                    $landingStatsSection = [
                        'is_visible' => (bool) $ls->is_visible,
                        'eyebrow' => $ls->eyebrow,
                        'heading' => $ls->heading,
                        'subheading' => $ls->subheading,
                        'trust_bar_items' => is_array($tb) ? $tb : [],
                    ];
                }
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('landing_stats')) {
                $landingStatsFromCms = true;
                $landingStatsTableHasRows = \App\Models\LandingStat::query()->exists();
                $landingStatsItems = \App\Models\LandingStat::query()
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get(['icon', 'value_prefix', 'value_number', 'value_suffix', 'value_static', 'title', 'description'])
                    ->map(static function (\App\Models\LandingStat $s): array {
                        return [
                            'icon' => $s->icon ?: 'tabler-chart-bar',
                            'value_prefix' => (string) ($s->value_prefix ?? ''),
                            'value_number' => $s->value_number !== null ? (float) $s->value_number : null,
                            'value_suffix' => (string) ($s->value_suffix ?? ''),
                            'value_static' => $s->value_static,
                            'title' => $s->title,
                            'description' => $s->description,
                        ];
                    })
                    ->values()
                    ->all();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('landing_footer_settings')) {
                $landingFooter = \App\Models\LandingFooterSetting::publicPayload();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('landing_about_settings')) {
                \App\Models\LandingAboutSetting::instance();
                $about = \App\Models\LandingAboutSetting::query()->orderBy('id')->first();
                if ($about !== null) {
                    $landingAboutSection = $about->toPublicPayload();
                }
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('landing_feature_items')) {
                $landingFeatureItems = \App\Models\LandingFeatureItem::query()
                    ->activeOrdered()
                    ->get(['icon', 'title', 'description'])
                    ->map(static function (\App\Models\LandingFeatureItem $f): array {
                        return [
                            'icon' => $f->icon ?: 'tabler-award',
                            'title' => $f->title,
                            'desc' => $f->description,
                        ];
                    })
                    ->values()
                    ->all();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('landing_process_steps')) {
                $landingProcessSteps = \App\Models\LandingProcessStep::query()
                    ->activeOrdered()
                    ->get(['icon', 'title', 'description'])
                    ->map(static function (\App\Models\LandingProcessStep $s, int $idx): array {
                        return [
                            'step' => $idx + 1,
                            'icon' => $s->icon ?: 'tabler-circle-check',
                            'title' => $s->title,
                            'desc' => $s->description,
                        ];
                    })
                    ->values()
                    ->all();
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::channel('single')->warning('Landing site data', ['message' => $e->getMessage()]);
        }

        $seoService = app(\App\Services\Seo\SeoService::class);

        return Inertia::render('pages/front-pages/landing-page/index', [
            'siteContactInfos' => $contactInfos,
            'siteServices' => $services,
            'seo' => $seoService->landingMeta(),
            'jsonLdGraph' => $seoService->landingJsonLdGraph(),
            'landingTrustHeading' => $trustHeading,
            'landingTrustedPartners' => $trustedPartners,
            'landingResourceArticles' => $landingResourceArticles,
            'landingArticlesSectionLabel' => $landingArticlesSectionLabel,
            'landingArticlesSectionDescription' => $landingArticlesSectionDescription,
            'landingStatsSection' => $landingStatsSection,
            'landingStatsItems' => $landingStatsItems,
            'landingStatsFromCms' => $landingStatsFromCms,
            'landingStatsTableHasRows' => $landingStatsTableHasRows,
            'landingFooter' => $landingFooter,
            'landingAboutSection' => $landingAboutSection,
            'landingFeatureItems' => $landingFeatureItems,
            'landingProcessSteps' => $landingProcessSteps,
        ])->toResponse(request())->header(
            'Cache-Control',
            config('app.debug')
                ? 'no-store, no-cache, must-revalidate, max-age=0'
                : 'public, max-age=120, stale-while-revalidate=300'
        );
    } catch (\Throwable $e) {
        \Illuminate\Support\Facades\Log::channel('single')->error('Root route (/) failed', [
            'message' => $e->getMessage(),
            'exception' => get_class($e),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString(),
        ]);
        $message = config('app.debug') ? $e->getMessage() : 'حدث خطأ في الخادم. تحقق من storage/logs/laravel.log أو نفّذ: php artisan config:cache && php artisan view:clear';

        return response(
            '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>خطأ في الخادم</title>'
            .'<style>body{font-family:system-ui,sans-serif;max-width:560px;margin:2rem auto;padding:1rem;line-height:1.6;}'
            .'h1{color:#b91c1c;} code{background:#f1f5f9;padding:.2em .4em;border-radius:4px;} .box{background:#fef2f2;border:1px solid #fecaca;padding:1rem;border-radius:8px;margin:1rem 0;}</style></head><body>'
            .'<h1>خطأ في الخادم (500)</h1>'
            .'<div class="box"><p>'.htmlspecialchars($message).'</p></div>'
            .'<p>جرّب: <code>php artisan config:cache</code> ثم <code>php artisan view:clear</code>. تأكد من صلاحيات <code>storage/</code> و<code>bootstrap/cache/</code> وأن <code>npm run build</code> منفّذ.</p>'
            .'<p><a href="/login">تسجيل الدخول</a></p></body></html>',
            500
        )->header('Content-Type', 'text/html; charset=utf-8');
    }
})->name('landing');

Route::post('/landing/contact', [\App\Http\Controllers\LandingContactController::class, 'store'])
    ->name('landing.contact')
    ->middleware('throttle:10,1');

// إشعارات: مسارات عامة (بدون auth) — الـ controller يرجع فارغاً إن لم يكن المستخدم مسجلاً لتفادي 500
// throttle: يحدّ الاستطلاع/التاريخ بدون جلسة ويقلل إساءة الاستخدام
Route::middleware(['throttle:90,1'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/history', [NotificationController::class, 'history'])->name('notifications.history');
});

Route::get('/landing/contacts', [\App\Http\Controllers\LandingContactController::class, 'index'])
    ->name('landing.contacts.index')->middleware(['auth:web', 'ensure.user.active', 'can:landing.contacts.view']);
Route::get('/landing/contacts/{contact}', [\App\Http\Controllers\LandingContactController::class, 'show'])
    ->name('landing.contacts.show')->middleware(['auth:web', 'ensure.user.active', 'can:landing.contacts.view']);
Route::get('/landing/contacts/{contact}/edit', [\App\Http\Controllers\LandingContactController::class, 'edit'])
    ->name('landing.contacts.edit')->middleware(['auth:web', 'ensure.user.active', 'can:landing.contacts.edit']);
Route::put('/landing/contacts/{contact}', [\App\Http\Controllers\LandingContactController::class, 'update'])
    ->name('landing.contacts.update')->middleware(['auth:web', 'ensure.user.active', 'can:landing.contacts.edit']);
Route::delete('/landing/contacts/{contact}', [\App\Http\Controllers\LandingContactController::class, 'destroy'])
    ->name('landing.contacts.destroy')->middleware(['auth:web', 'ensure.user.active', 'can:landing.contacts.delete']);

// مركز محتوى الصفحة الرئيسية — خريطة لكل الشاشات المرتبطة بالموقع العام
Route::get('/landing/content', [\App\Http\Controllers\LandingContentHubController::class, 'index'])
    ->name('landing.content.index')
    ->middleware(['auth:web', 'ensure.user.active', 'can:landing.content.hub']);

// قسم «يثق بنا» على صفحة اللاندينغ — صلاحيات landing.trusted.* (سوبر أدمن فقط في الـ seeder الافتراضي)
Route::prefix('landing/trust')->name('landing.trust.')->middleware(['auth:web', 'ensure.user.active'])->group(function () {
    Route::get('/', [\App\Http\Controllers\LandingTrustController::class, 'index'])->name('index')->middleware('can:landing.trusted.view');
    Route::put('/heading', [\App\Http\Controllers\LandingTrustController::class, 'updateHeading'])->name('heading.update')->middleware('can:landing.trusted.edit');
    Route::get('/partners/create', [\App\Http\Controllers\LandingTrustController::class, 'create'])->name('partners.create')->middleware('can:landing.trusted.create');
    Route::post('/partners', [\App\Http\Controllers\LandingTrustController::class, 'store'])->name('partners.store')->middleware('can:landing.trusted.create');
    Route::get('/partners/{partner}/edit', [\App\Http\Controllers\LandingTrustController::class, 'edit'])->name('partners.edit')->middleware('can:landing.trusted.edit');
    Route::put('/partners/{partner}', [\App\Http\Controllers\LandingTrustController::class, 'update'])->name('partners.update')->middleware('can:landing.trusted.edit');
    Route::delete('/partners/{partner}', [\App\Http\Controllers\LandingTrustController::class, 'destroy'])->name('partners.destroy')->middleware('can:landing.trusted.delete');
});

// قسم «أرقامنا تتحدث» على اللاندينغ — صلاحيات landing.stats.*
Route::prefix('landing/footer')->name('landing.footer.')->middleware(['auth:web', 'ensure.user.active'])->group(function () {
    Route::get('/', [\App\Http\Controllers\LandingFooterSettingController::class, 'index'])->name('index')->middleware('can:landing.footer.view');
    Route::put('/', [\App\Http\Controllers\LandingFooterSettingController::class, 'update'])->name('update')->middleware('can:landing.footer.edit');
});

Route::prefix('landing/stats')->name('landing.stats.')->middleware(['auth:web', 'ensure.user.active'])->group(function () {
    Route::get('/', [\App\Http\Controllers\LandingStatsController::class, 'index'])->name('index')->middleware('can:landing.stats.view');
    Route::put('/section', [\App\Http\Controllers\LandingStatsController::class, 'updateSection'])->name('section.update')->middleware('can:landing.stats.edit');
    Route::get('/items/create', [\App\Http\Controllers\LandingStatsController::class, 'create'])->name('items.create')->middleware('can:landing.stats.create');
    Route::post('/items', [\App\Http\Controllers\LandingStatsController::class, 'store'])->name('items.store')->middleware('can:landing.stats.create');
    Route::get('/items/{stat}/edit', [\App\Http\Controllers\LandingStatsController::class, 'edit'])->name('items.edit')->middleware('can:landing.stats.edit');
    Route::put('/items/{stat}', [\App\Http\Controllers\LandingStatsController::class, 'update'])->name('items.update')->middleware('can:landing.stats.edit');
    Route::delete('/items/{stat}', [\App\Http\Controllers\LandingStatsController::class, 'destroy'])->name('items.destroy')->middleware('can:landing.stats.delete');
});

// قسم «من نحن» و «لماذا نحن» — صلاحيات landing.about.*
Route::prefix('landing/about')->name('landing.about.')->middleware(['auth:web', 'ensure.user.active'])->group(function () {
    Route::get('/', [\App\Http\Controllers\LandingAboutController::class, 'index'])->name('index')->middleware('can:landing.about.view');
    Route::put('/section', [\App\Http\Controllers\LandingAboutController::class, 'updateSection'])->name('section.update')->middleware('can:landing.about.edit');
    Route::get('/features/create', [\App\Http\Controllers\LandingAboutController::class, 'create'])->name('features.create')->middleware('can:landing.about.create');
    Route::post('/features', [\App\Http\Controllers\LandingAboutController::class, 'store'])->name('features.store')->middleware('can:landing.about.create');
    Route::get('/features/{feature}/edit', [\App\Http\Controllers\LandingAboutController::class, 'edit'])->name('features.edit')->middleware('can:landing.about.edit');
    Route::put('/features/{feature}', [\App\Http\Controllers\LandingAboutController::class, 'update'])->name('features.update')->middleware('can:landing.about.edit');
    Route::delete('/features/{feature}', [\App\Http\Controllers\LandingAboutController::class, 'destroy'])->name('features.destroy')->middleware('can:landing.about.delete');
    Route::get('/process/create', [\App\Http\Controllers\LandingAboutController::class, 'createProcess'])->name('process.create')->middleware('can:landing.about.create');
    Route::post('/process', [\App\Http\Controllers\LandingAboutController::class, 'storeProcess'])->name('process.store')->middleware('can:landing.about.create');
    Route::get('/process/{step}/edit', [\App\Http\Controllers\LandingAboutController::class, 'editProcess'])->name('process.edit')->middleware('can:landing.about.edit');
    Route::put('/process/{step}', [\App\Http\Controllers\LandingAboutController::class, 'updateProcess'])->name('process.update')->middleware('can:landing.about.edit');
    Route::delete('/process/{step}', [\App\Http\Controllers\LandingAboutController::class, 'destroyProcess'])->name('process.destroy')->middleware('can:landing.about.delete');
});

// Site content (معلومات الاتصال + الخدمات في الهيدر/اللاندينغ) — CRUD يظهر على الموقع فوراً
Route::prefix('site')->name('site.')->middleware(['auth:web', 'ensure.user.active'])->group(function () {
    Route::get('contact-infos', [\App\Http\Controllers\SiteContactInfoController::class, 'index'])->name('contact-infos.index')->middleware('can:site.contact_infos.view');
    Route::get('contact-infos/create', [\App\Http\Controllers\SiteContactInfoController::class, 'create'])->name('contact-infos.create')->middleware('can:site.contact_infos.create');
    Route::post('contact-infos', [\App\Http\Controllers\SiteContactInfoController::class, 'store'])->name('contact-infos.store')->middleware('can:site.contact_infos.create');
    Route::get('contact-infos/{site_contact_info}/edit', [\App\Http\Controllers\SiteContactInfoController::class, 'edit'])->name('contact-infos.edit')->middleware('can:site.contact_infos.edit');
    Route::put('contact-infos/{site_contact_info}', [\App\Http\Controllers\SiteContactInfoController::class, 'update'])->name('contact-infos.update')->middleware('can:site.contact_infos.edit');
    Route::delete('contact-infos/{site_contact_info}', [\App\Http\Controllers\SiteContactInfoController::class, 'destroy'])->name('contact-infos.destroy')->middleware('can:site.contact_infos.delete');

    Route::get('services', [\App\Http\Controllers\SiteServiceController::class, 'index'])->name('services.index')->middleware('can:site.services.view');
    Route::get('services/create', [\App\Http\Controllers\SiteServiceController::class, 'create'])->name('services.create')->middleware('can:site.services.create');
    Route::post('services', [\App\Http\Controllers\SiteServiceController::class, 'store'])->name('services.store')->middleware('can:site.services.create');
    Route::get('services/{service}/edit', [\App\Http\Controllers\SiteServiceController::class, 'edit'])->name('services.edit')->middleware('can:site.services.edit');
    Route::put('services/{service}', [\App\Http\Controllers\SiteServiceController::class, 'update'])->name('services.update')->middleware('can:site.services.edit');
    Route::delete('services/{service}', [\App\Http\Controllers\SiteServiceController::class, 'destroy'])->name('services.destroy')->middleware('can:site.services.delete');

    Route::get('resource-articles', [\App\Http\Controllers\SiteResourceArticleController::class, 'index'])->name('resource-articles.index')->middleware('can:site.resource_articles.view');
    Route::get('resource-articles/create', [\App\Http\Controllers\SiteResourceArticleController::class, 'create'])->name('resource-articles.create')->middleware('can:site.resource_articles.create');
    Route::post('resource-articles', [\App\Http\Controllers\SiteResourceArticleController::class, 'store'])->name('resource-articles.store')->middleware('can:site.resource_articles.create');
    Route::get('resource-articles/{article}/edit', [\App\Http\Controllers\SiteResourceArticleController::class, 'edit'])->name('resource-articles.edit')->middleware('can:site.resource_articles.edit');
    Route::put('resource-articles/{article}', [\App\Http\Controllers\SiteResourceArticleController::class, 'update'])->name('resource-articles.update')->middleware('can:site.resource_articles.edit');
    Route::delete('resource-articles/{article}', [\App\Http\Controllers\SiteResourceArticleController::class, 'destroy'])->name('resource-articles.destroy')->middleware('can:site.resource_articles.delete');

    // إعدادات قسم المقالات (العنوان + الظهور)
    Route::get('blog-settings', [\App\Http\Controllers\BlogSectionSettingController::class, 'edit'])->name('blog-settings.edit')->middleware('can:site.blog_settings.edit');
    Route::put('blog-settings', [\App\Http\Controllers\BlogSectionSettingController::class, 'update'])->name('blog-settings.update')->middleware('can:site.blog_settings.edit');

    // العملاء المحتملين من المقالات
    Route::get('article-leads', [\App\Http\Controllers\ArticleLeadController::class, 'index'])->name('article-leads.index')->middleware('can:site.article_leads.view');
    Route::delete('article-leads/{lead}', [\App\Http\Controllers\ArticleLeadController::class, 'destroy'])->name('article-leads.destroy')->middleware('can:site.article_leads.delete');
});

// Auth Routes
Route::get('/login', function () {
    return Inertia::render('Auth/Login', [
        'canResetPassword' => true,
        'status' => session('status'),
    ]);
})->name('login')->middleware('guest');

Route::post('/login', [AuthenticatedSessionController::class, 'store'])
    ->middleware(array_filter([
        'guest',
        'throttle:login-post-ip',
        config('fortify.limiters.login') ? 'throttle:'.config('fortify.limiters.login') : null,
    ]));

// Web 2FA challenge (Fortify package routes are disabled via Fortify::ignoreRoutes())
Route::get('/two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'create'])
    ->middleware(['guest'])
    ->name('two-factor.login');

Route::post('/two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'store'])
    ->middleware(array_filter([
        'guest',
        config('fortify.limiters.two-factor') ? 'throttle:'.config('fortify.limiters.two-factor') : null,
    ]))
    ->name('two-factor.login.store');

// Confirm password (required before enabling/disabling 2FA when confirmPassword=true)
Route::get('/user/confirm-password', [ConfirmablePasswordController::class, 'show'])
    ->middleware(['auth:web', 'ensure.user.active'])
    ->name('password.confirm');

Route::get('/user/confirmed-password-status', [ConfirmedPasswordStatusController::class, 'show'])
    ->middleware(['auth:web', 'ensure.user.active'])
    ->name('password.confirmation');

Route::post('/user/confirm-password', [ConfirmablePasswordController::class, 'store'])
    ->middleware(['auth:web', 'ensure.user.active'])
    ->name('password.confirm.store');

// 2FA management (authenticated)
Route::middleware(['auth:web', 'ensure.user.active', 'password.confirm'])->group(function () {
    Route::post('/user/two-factor-authentication', [TwoFactorAuthenticationController::class, 'store'])
        ->name('two-factor.enable');
    Route::post('/user/confirmed-two-factor-authentication', [ConfirmedTwoFactorAuthenticationController::class, 'store'])
        ->name('two-factor.confirm');
    Route::delete('/user/two-factor-authentication', [TwoFactorAuthenticationController::class, 'destroy'])
        ->name('two-factor.disable');
    Route::get('/user/two-factor-qr-code', [TwoFactorQrCodeController::class, 'show'])
        ->name('two-factor.qr-code');
    Route::get('/user/two-factor-secret-key', [TwoFactorSecretKeyController::class, 'show'])
        ->name('two-factor.secret-key');
    Route::get('/user/two-factor-recovery-codes', [RecoveryCodeController::class, 'index'])
        ->name('two-factor.recovery-codes');
    Route::post('/user/two-factor-recovery-codes', [RecoveryCodeController::class, 'store'])
        ->name('two-factor.regenerate-recovery-codes');
});

// رابط موقع لتسجيل الدخول كأدمن — متاح فقط في بيئة التطوير (استخدم: php artisan login:admin)
if (app()->environment('local')) {
    Route::get('/dev/login-as-admin', function (LoginAsAdminService $loginService) {
        $user = $loginService->loginAsAdmin(null, true);
        if (! $user) {
            abort(404, 'لم يتم العثور على مستخدم أدمن نشط.');
        }

        return redirect()->intended(config('fortify.home'));
    })->name('login-as-admin')->middleware(['web', 'guest', 'signed']);

    // Force-clear frontend storage (localStorage, sessionStorage) then redirect — for cache recovery
    Route::get('/dev/clear-storage', function () {
        $redirect = request()->query('redirect', config('fortify.home', '/dashboard'));

        return response()->view('dev.clear-storage', ['redirect' => $redirect], 200)
            ->header('Cache-Control', 'no-store');
    })->name('dev.clear-storage');
}

// Logout: POST only (prevents logout via crafted GET links). CSRF-exempt in bootstrap/app.php so a stale token never blocks it.
// Guests may POST /logout and still land on /login (idempotent).
Route::post('/logout', function () {
    if (auth()->check()) {
        $user = auth()->user();
        $sessionId = request()->session()->getId();
        \App\Services\UserSessionRegistry::deleteByLaravelSessionId($sessionId);
        \App\Services\AuditService::logLogout($user);
        \App\Services\UserSecurityActivityService::recordLogout($user, $sessionId);
        auth()->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
    }

    return redirect('/login');
})->name('logout');

// Legacy GET /logout: do not destroy the session (CSRF-safe). Point users to login.
Route::get('/logout', function () {
    return redirect('/login');
});

// إنشاء الحساب معطّل — إعادة توجيه إلى صفحة تسجيل الدخول
Route::get('/register', function () {
    return redirect()->route('login');
})->name('register')->middleware('guest');

Route::post('/register', function () {
    abort(404, 'إنشاء الحساب غير متاح.');
})->middleware(['guest']);

Route::get('/forgot-password', function () {
    return Inertia::render('Auth/ForgotPasswordRequest');
})->name('password.request')->middleware('guest');

Route::post('/forgot-password', [ForgotPasswordAdminRequestController::class, 'store'])
    ->name('password.email')
    ->middleware(['guest', 'throttle:10,1']);

Route::get('/reset-password/{token}', function ($token) {
    return Inertia::render('pages/pages/authentication/reset-password-v2', ['token' => $token, 'email' => request()->email]);
})->name('password.reset')->middleware('guest');

Route::post('/reset-password', [NewPasswordController::class, 'store'])
    ->name('password.update')->middleware('guest');

Route::get('/pages/user-profile/{tab}', [App\Http\Controllers\UserProfileController::class, 'show'])
    ->name('pages.user-profile.tab')
    ->middleware(['auth:web', 'ensure.user.active']);

Route::put('/user-profile/basic', [App\Http\Controllers\UserProfileController::class, 'updateBasic'])
    ->name('user-profile.update-basic')
    ->middleware(['auth:web', 'ensure.user.active']);

Route::patch('/user-profile/notification-preferences', [App\Http\Controllers\UserProfileController::class, 'updateNotificationPreferences'])
    ->name('user-profile.update-notification-preferences')
    ->middleware(['auth:web', 'ensure.user.active']);

Route::prefix('user-profile/push')->name('user-profile.push.')->middleware(['auth:web', 'ensure.user.active'])->group(function () {
    Route::get('/status', [WebPushSubscriptionController::class, 'status'])->name('status');
    Route::post('/subscribe', [WebPushSubscriptionController::class, 'subscribe'])->name('subscribe');
    Route::post('/unsubscribe', [WebPushSubscriptionController::class, 'unsubscribe'])->name('unsubscribe');
    Route::post('/test', [WebPushSubscriptionController::class, 'sendTest'])->name('test');
});

Route::get('/account/settings', [App\Http\Controllers\AccountSettingsController::class, 'index'])
    ->name('account.settings')
    ->middleware(['auth:web', 'ensure.user.active']);

Route::get('/account/security', [App\Http\Controllers\AccountSecurityController::class, 'index'])
    ->name('account.security')
    ->middleware(['auth:web', 'ensure.user.active']);

Route::prefix('system/trash')->name('system.trash.')->middleware(['auth:web', 'ensure.user.active', 'can:settings.trash.restore'])->group(function () {
    Route::get('/', [App\Http\Controllers\TrashController::class, 'index'])->name('index');
    Route::post('{type}/{id}/restore', [App\Http\Controllers\TrashController::class, 'restore'])->name('restore')->whereNumber('id');
});

Route::prefix('system/settings')->name('system.settings.')->middleware(['auth:web', 'ensure.user.active'])->group(function () {
    Route::get('/', [\App\Http\Controllers\SystemSettingController::class, 'hub'])
        ->name('edit')
        ->middleware('can:settings.system.view');
    Route::get('/general', [\App\Http\Controllers\SystemSettingController::class, 'edit'])
        ->name('general')
        ->middleware('can:settings.system.view');
    Route::get('/modules/{module}', [\App\Http\Controllers\SystemSettingController::class, 'module'])
        ->name('module')
        ->middleware('can:settings.system.view');
    Route::put('/modules/{module}', [\App\Http\Controllers\SystemSettingController::class, 'updateModule'])
        ->name('module.update')
        ->middleware('can:settings.system.edit');
    Route::put('/', [\App\Http\Controllers\SystemSettingController::class, 'update'])
        ->name('update')
        ->middleware('can:settings.system.edit');
    // الصلاحية داخل CrmOptionController حسب النوع (أنواع الوحدات: clients.manage_unit_options)
    Route::prefix('crm-options/{type}')->name('crm-options.')
        ->whereIn('type', array_keys(\App\Models\CrmOption::TYPES))
        ->controller(\App\Http\Controllers\CrmOptionController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/{crmOption}', 'update')->name('update');
            Route::delete('/{crmOption}', 'destroy')->name('destroy');
            Route::post('/restore-defaults', 'restoreDefaults')->name('restore-defaults');
        });
    // الصلاحية (clients.stages.edit) داخل الكنترولر
    Route::get('/stage-fields', [\App\Http\Controllers\WorkflowStageController::class, 'fields'])->name('stage-fields.index');
    Route::post('/stage-fields', [\App\Http\Controllers\WorkflowStageController::class, 'storeDefault'])->name('stage-fields.store');
    Route::put('/stage-fields/{key}', [\App\Http\Controllers\WorkflowStageController::class, 'saveFields'])->name('stage-fields.update');
    Route::put('/stage-fields/{key}/name', [\App\Http\Controllers\WorkflowStageController::class, 'renameDefault'])->name('stage-fields.name');
    Route::delete('/stage-fields/{key}', [\App\Http\Controllers\WorkflowStageController::class, 'destroyDefault'])->name('stage-fields.destroy');
    Route::post('/stage-fields-order', [\App\Http\Controllers\WorkflowStageController::class, 'reorderDefault'])->name('stage-fields.order');
    Route::prefix('crm-stages')->name('crm-stages.')->middleware('can:clients.manage_lead_statuses')
        ->controller(\App\Http\Controllers\LeadStatusController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/reorder', 'reorder')->name('reorder');
            Route::post('/pipelines', 'storePipeline')->name('pipelines.store');
            Route::put('/pipelines/{leadPipeline}', 'updatePipeline')->name('pipelines.update');
            Route::delete('/pipelines/{leadPipeline}', 'destroyPipeline')->name('pipelines.destroy');
            Route::post('/{leadStatus}/sub-statuses', 'storeSubStatus')->name('sub-statuses.store');
            Route::put('/sub-statuses/{leadSubStatus}', 'updateSubStatus')->name('sub-statuses.update');
            Route::delete('/sub-statuses/{leadSubStatus}', 'destroySubStatus')->name('sub-statuses.destroy');
        });
    Route::prefix('crm-teams')->name('crm-teams.')->controller(\App\Http\Controllers\CrmTeamController::class)->group(function () {
        Route::get('/', 'index')->name('index')->middleware('can:settings.system.view');
        Route::post('/', 'store')->name('store')->middleware('can:settings.system.edit');
        Route::put('/{crmTeam}', 'update')->name('update')->middleware('can:settings.system.edit');
        Route::delete('/{crmTeam}', 'destroy')->name('destroy')->middleware('can:settings.system.edit');
    });
    Route::get('/{form}-form', [\App\Http\Controllers\CrmClientFormController::class, 'edit'])->name('forms.edit')
        ->whereIn('form', array_keys(\App\Http\Controllers\CrmClientFormController::FORMS))->middleware('can:settings.system.view');
    Route::put('/{form}-form', [\App\Http\Controllers\CrmClientFormController::class, 'update'])->name('forms.update')
        ->whereIn('form', array_keys(\App\Http\Controllers\CrmClientFormController::FORMS))->middleware('can:settings.system.edit');
    Route::get('/project-stages', [\App\Http\Controllers\Work\ProjectStageController::class, 'edit'])->name('project-stages.edit')->middleware('can:settings.system.view');
    Route::put('/project-stages', [\App\Http\Controllers\Work\ProjectStageController::class, 'update'])->name('project-stages.update')->middleware('can:settings.system.edit');
    Route::get('/crm-assignment', [\App\Http\Controllers\CrmAutoAssignmentController::class, 'edit'])->name('crm-assignment.edit')->middleware('can:settings.system.view');
    Route::put('/crm-assignment', [\App\Http\Controllers\CrmAutoAssignmentController::class, 'update'])->name('crm-assignment.update')->middleware('can:settings.system.edit');
});

// تحديث كلمة المرور (يجب أن يكون قبل أي route يحتوي /user/{id} حتى لا يُطابق path /user/password)
Route::put('/user/password', [\Laravel\Fortify\Http\Controllers\PasswordController::class, 'update'])
    ->name('user-password.update')
    ->middleware(['web', 'auth:web', 'ensure.user.active']);

// 403 Unauthorized page (no auth required so user can see message; intended URL in query)
Route::get('/unauthorized', function () {
    return Inertia::render('errors/UnifiedErrorPage', [
        'type' => 'permission_denied',
        'intended' => request()->query('intended', '/dashboard'),
    ]);
})->name('unauthorized')->middleware(['auth:web', 'ensure.user.active']);

// Professional error pages (client + server)
Route::get('/errors/unified', function () {
    return Inertia::render('errors/UnifiedErrorPage', [
        'type' => request()->query('type', 'unexpected_system_error'),
        'message' => request()->query('message'),
        'operation' => request()->query('operation'),
        'networkStatus' => request()->query('networkStatus'),
        'timestamp' => request()->query('timestamp') ? (int) request()->query('timestamp') : time() * 1000,
    ]);
})->name('errors.unified');

Route::get('/errors/offline', function () {
    return Inertia::render('errors/OfflinePage');
})->name('errors.offline');

// Dashboard
Route::middleware(['auth:web', 'ensure.user.active'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard')
        ->middleware('can:dashboard.view');
    Route::get('/dashboard/updates', [DashboardController::class, 'updates'])->name('dashboard.updates')
        ->middleware('can:dashboard.view');

    // Notifications: POST/DELETE فقط داخل auth (GET معرّفة أعلاه كمسارات عامة)
    Route::prefix('notifications')->name('notifications.')->middleware(['can:notifications.view', 'throttle:120,1'])->group(function () {
        Route::post('/read-all', [NotificationController::class, 'markAllRead'])->name('read-all');
        Route::post('/{id}/read', [NotificationController::class, 'markRead'])->name('read');
        Route::delete('/{id}', [NotificationController::class, 'destroy'])->name('destroy');
    });

    // توحيد مع «إدارة الموقع»: المسار القديم /contact → CRUD
    // ملاحظة: /services محجوز للواجهة العامة (public.services.index) — لوحة الإدارة على /site/services
    Route::redirect('/contact', '/site/contact-infos')->name('contact.index');

    // Roles and Permissions (حسب صلاحية المستخدم)
    // Roles and Permissions — single route set (no duplicates); use route('roles.index') or route('roles.show', $role)
    Route::prefix('roles')->name('roles.')->middleware('can:settings.roles.view')->group(function () {
        Route::get('/', [\App\Http\Controllers\RoleController::class, 'index'])->name('index');
        Route::redirect('/dashboard', '/roles')->name('dashboard');
        Route::get('/create', [\App\Http\Controllers\RoleController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\RoleController::class, 'store'])->name('store')->middleware('can:settings.roles.manage');
        Route::get('/{role}', [\App\Http\Controllers\RoleController::class, 'show'])->name('show');
        Route::get('/{role}/edit', [\App\Http\Controllers\RoleController::class, 'edit'])->name('edit');
        Route::put('/{role}', [\App\Http\Controllers\RoleController::class, 'update'])->name('update')->middleware('can:settings.roles.manage');
        Route::delete('/{role}', [\App\Http\Controllers\RoleController::class, 'destroy'])->name('destroy')->middleware('can:settings.roles.manage');
        Route::post('/{role}/duplicate', [\App\Http\Controllers\RoleController::class, 'duplicate'])->name('duplicate')->middleware('can:settings.roles.manage');
        Route::post('/{role}/assign-user', [\App\Http\Controllers\RoleController::class, 'assignToUser'])->name('assign-user')->middleware('can:settings.roles.edit');
        Route::post('/{role}/remove-user', [\App\Http\Controllers\RoleController::class, 'removeFromUser'])->name('remove-user')->middleware('can:settings.roles.edit');
    });

    Route::prefix('permissions')->name('permissions.')->middleware('can:settings.permissions.view')->group(function () {
        Route::redirect('/dashboard', '/roles')->name('dashboard');
        Route::redirect('/', '/roles')->name('index');
        Route::redirect('/matrix', '/roles')->name('matrix');
        Route::post('/matrix/toggle', [\App\Http\Controllers\PermissionController::class, 'toggleRolePermission'])->name('matrix.toggle')->middleware('can:settings.permissions.manage');
        Route::post('/', [\App\Http\Controllers\PermissionController::class, 'store'])->name('store')->middleware('can:settings.permissions.manage');
        Route::put('/{permission}', [\App\Http\Controllers\PermissionController::class, 'update'])->name('update')->middleware('can:settings.permissions.manage');
        Route::delete('/{permission}', [\App\Http\Controllers\PermissionController::class, 'destroy'])->name('destroy')->middleware('can:settings.permissions.manage');
    });

    Route::get('/audit-logs', [\App\Http\Controllers\AuditLogController::class, 'index'])
        ->name('audit-logs.index')
        ->middleware('can:audit_logs.view');

    Route::get('/system-log', [\App\Http\Controllers\SystemLogController::class, 'index'])
        ->name('system-log.index')
        ->middleware('can:audit_logs.view');

    // AI ERP Brain — Global monitoring dashboard (admin/superadmin)
    Route::prefix('ai-erp-brain')->name('ai-erp-brain.')->middleware('can:settings.ai_brain.view')->group(function () {
        Route::get('/', [\App\Http\Controllers\AiErpBrainController::class, 'index'])->name('index');
        Route::post('/run', [\App\Http\Controllers\AiErpBrainController::class, 'runNow'])->name('run');
        Route::get('/alerts', [\App\Http\Controllers\AiErpBrainController::class, 'alerts'])->name('alerts');
        Route::post('/alerts/{alert}/resolve', [\App\Http\Controllers\AiErpBrainController::class, 'resolve'])->name('alerts.resolve');
    });

    // Autonomous System — Self-monitoring, self-testing, self-healing dashboard (same permission as AI Brain)
    Route::prefix('autonomous-system')->name('autonomous-system.')->middleware('can:settings.ai_brain.view')->group(function () {
        Route::get('/', [\App\Http\Controllers\AutonomousSystemController::class, 'index'])->name('index');
        Route::post('/run', [\App\Http\Controllers\AutonomousSystemController::class, 'runNow'])->name('run');
        Route::post('/alerts/{alert}/resolve', [\App\Http\Controllers\AutonomousSystemController::class, 'resolveAlert'])->name('resolve');
    });

    // Frontend console errors reporting (any authenticated user — used by SPA to report JS errors)
    Route::post('/autonomous-system/report-frontend-error', [\App\Http\Controllers\AutonomousSystemController::class, 'reportFrontendError'])
        ->name('autonomous-system.report-frontend-error')
        ->middleware('throttle:30,1');
    Route::post('/autonomous-system/sync-client-logs', [\App\Http\Controllers\AutonomousSystemController::class, 'syncClientLogs'])
        ->name('autonomous-system.sync-client-logs')
        ->middleware('throttle:10,1');

    // Observability — Central errors, alerts, system status (audit_logs.view)
    Route::prefix('observability')->name('observability.')->middleware('can:audit_logs.view')->group(function () {
        Route::get('/', [\App\Http\Controllers\ObservabilityController::class, 'dashboard'])->name('dashboard');
        Route::get('/api/dashboard', [\App\Http\Controllers\ObservabilityController::class, 'apiDashboard'])->name('api.dashboard');
        Route::get('/errors', [\App\Http\Controllers\ObservabilityController::class, 'errors'])->name('errors');
        Route::get('/errors/{error}', [\App\Http\Controllers\ObservabilityController::class, 'showError'])->name('errors.show');
        Route::post('/errors/{error}/resolve', [\App\Http\Controllers\ObservabilityController::class, 'resolveError'])->name('errors.resolve');
        Route::get('/alerts', [\App\Http\Controllers\ObservabilityController::class, 'alerts'])->name('alerts');
        Route::post('/alerts/{alert}/acknowledge', [\App\Http\Controllers\ObservabilityController::class, 'acknowledgeAlert'])->name('alerts.acknowledge');
    });

    // Users (view user profile — requires users.view or own profile handled in controller)
    Route::get('/user/{id}', [\App\Http\Controllers\UserController::class, 'show'])->name('user.show')
        ->middleware('can:users.view');

    // User Access Management (Direct Permissions)
    Route::prefix('user-access')->name('user-access.')->middleware('can:settings.roles.view')->group(function () {
        Route::get('/{user}/edit', [\App\Http\Controllers\HR\UserAccessController::class, 'edit'])->name('edit');
        Route::put('/{user}', [\App\Http\Controllers\HR\UserAccessController::class, 'update'])->name('update')->middleware('can:settings.roles.edit');
    });

    Route::post('/user-invites', [\App\Http\Controllers\HR\UserInviteController::class, 'store'])
        ->name('user-invites.store')
        ->middleware('can:settings.roles.edit');

    // المكتب الفني — موديول مستقل؛ الحماية الدقيقة (مسؤول المرحلة) داخل المتحكم
    Route::prefix('technical-office')->name('technical-office.')->group(function () {
        $c = \App\Http\Controllers\TechnicalOfficeController::class;
        Route::get('/', [$c, 'index'])->name('index')->middleware('permission.any:workflow.materials.manage,workflow.materials.view');
        Route::post('/', [$c, 'storeRequest'])->name('store')->middleware('permission.any:workflow.materials.manage,workflow.materials.add');
        Route::get('overview', [$c, 'overview'])->name('overview')->middleware('permission.any:workflow.materials.manage,workflow.materials.view');
        Route::get('export', [$c, 'exportRequests'])->name('export')->middleware('permission.any:workflow.materials.manage,workflow.materials.export');
        Route::get('template', [$c, 'requestsTemplate'])->name('template')->middleware('permission.any:workflow.materials.manage,workflow.materials.import');
        Route::post('import', [$c, 'importRequests'])->name('import')->middleware('permission.any:workflow.materials.manage,workflow.materials.import');
        Route::get('shortages', [$c, 'shortages'])->name('shortages')->middleware('permission.any:workflow.materials.manage,workflow.materials.view');
        Route::get('shortages/export', [$c, 'exportShortages'])->name('shortages.export')->middleware('permission.any:workflow.materials.manage,workflow.materials.export');
        Route::get('shortages/template', [$c, 'shortagesTemplate'])->name('shortages.template')->middleware('permission.any:workflow.materials.manage,workflow.materials.import');
        Route::post('shortages/import', [$c, 'importShortages'])->name('shortages.import')->middleware('permission.any:workflow.materials.manage,workflow.materials.import');
        Route::get('supply-orders/export', [$c, 'exportSupplyOrders'])->name('supply-orders.export')->middleware('permission.any:workflow.materials.manage,workflow.materials.export');
        Route::get('supply-orders/template', [$c, 'supplyOrdersTemplate'])->name('supply-orders.template')->middleware('permission.any:workflow.materials.manage,workflow.materials.import');
        Route::post('supply-orders/import', [$c, 'importSupplyOrders'])->name('supply-orders.import')->middleware('permission.any:workflow.materials.manage,workflow.materials.import');
        Route::get('{client}/export', [$c, 'exportReview'])->name('review.export')->whereNumber('client')->middleware('permission.any:workflow.materials.manage,workflow.materials.export');
        Route::get('{client}/template', [$c, 'reviewTemplate'])->name('review.template')->whereNumber('client')->middleware('permission.any:workflow.materials.manage,workflow.materials.import');
        Route::post('{client}/import', [$c, 'importReview'])->name('review.import')->whereNumber('client')->middleware('permission.any:workflow.materials.manage,workflow.materials.import');
        Route::post('shortages', [$c, 'storeShortage'])->name('shortages.store')->middleware('permission.any:workflow.materials.manage,workflow.materials.add');
        Route::patch('supply-orders/{order}', [$c, 'updateSupplyOrder'])->name('supply-orders.update')->whereNumber('order')->middleware('permission.any:workflow.materials.manage,workflow.materials.add');
        Route::put('supply-orders/{order}', [$c, 'editSupplyOrder'])->name('supply-orders.edit')->whereNumber('order')->middleware('permission.any:workflow.materials.manage,workflow.materials.add');
        Route::get('{client}', [$c, 'show'])->name('show')->whereNumber('client')->middleware('permission.any:workflow.materials.manage,workflow.materials.view');
        Route::post('{client}/materials', [$c, 'storeMaterial'])->name('materials.store')->whereNumber('client')->middleware('permission.any:workflow.materials.manage,workflow.materials.add');
        Route::patch('{client}/materials/{material}', [$c, 'updateMaterial'])->name('materials.update')->whereNumber(['client', 'material'])->middleware('permission.any:workflow.materials.manage,workflow.materials.add');
        Route::post('{client}/supply-order', [$c, 'supplyOrder'])->name('supply-order')->whereNumber('client')->middleware('permission.any:workflow.materials.manage,workflow.materials.add');
        Route::post('{client}/complete', [$c, 'complete'])->name('complete')->whereNumber('client')->middleware('permission.any:workflow.materials.manage,workflow.materials.complete');
    });

    // CRM Deals — عرض عبر middleware؛ إنشاء/تعديل/حذف عبر authorize في المتحكم
    Route::prefix('crm')->name('crm.')->middleware('can:crm.deals.view')->group(function () {
        Route::get('dashboard', [\App\Http\Controllers\Crm\CrmDashboardController::class, 'index'])->name('dashboard');
        Route::get('deals', [\App\Http\Controllers\Crm\DealController::class, 'index'])->name('deals.index');
        Route::get('deals/create', [\App\Http\Controllers\Crm\DealController::class, 'create'])->name('deals.create')->middleware('can:crm.deals.create');
        Route::post('deals', [\App\Http\Controllers\Crm\DealController::class, 'store'])->name('deals.store')->middleware('can:crm.deals.create');
        Route::get('deals/{deal}', [\App\Http\Controllers\Crm\DealController::class, 'show'])->name('deals.show');
        Route::get('deals/{deal}/edit', [\App\Http\Controllers\Crm\DealController::class, 'edit'])->name('deals.edit')->middleware('can:crm.deals.edit');
        Route::put('deals/{deal}', [\App\Http\Controllers\Crm\DealController::class, 'update'])->name('deals.update')->middleware('can:crm.deals.edit');
        Route::delete('deals/{deal}', [\App\Http\Controllers\Crm\DealController::class, 'destroy'])->name('deals.destroy')->middleware('can:crm.deals.delete');
    });

    // Clients
    // Old /clients links (bookmarks, saved notifications).
    Route::get('clients/{path?}', fn (\Illuminate\Http\Request $request, string $path = '') => redirect()->to(
        url(rtrim("leads/{$path}", '/')).($request->getQueryString() ? '?'.$request->getQueryString() : '')
    ))->where('path', '.*');

    Route::prefix('leads')->name('clients.')->middleware('can:viewAny,App\Models\Client')->group(function () {
        // Main CRUD routes
        Route::get('/', [ClientController::class, 'index'])->name('index');
        Route::get('/export', [ClientController::class, 'export'])->name('export')->middleware('can:clients.export');
        Route::get('/import/template', [ClientController::class, 'downloadTemplate'])->name('import.template');
        Route::post('/import', [ClientController::class, 'import'])->name('import')->middleware('can:clients.create');
        Route::get('/create', [ClientController::class, 'create'])->name('create')->middleware('can:clients.create');
        Route::post('/', [ClientController::class, 'store'])->name('store')->middleware('can:clients.create');
        // مراحل المتابعة — قبل مسارات /{client}
        Route::post('/lead-statuses', [\App\Http\Controllers\LeadStatusController::class, 'store'])
            ->name('lead-statuses.store')->middleware('can:clients.manage_lead_statuses');
        Route::put('/lead-statuses/{leadStatus}', [\App\Http\Controllers\LeadStatusController::class, 'update'])
            ->name('lead-statuses.update')->middleware('can:clients.manage_lead_statuses');
        Route::delete('/lead-statuses/{leadStatus}', [\App\Http\Controllers\LeadStatusController::class, 'destroy'])
            ->name('lead-statuses.destroy')->middleware('can:clients.manage_lead_statuses');
        Route::patch('/{client}/lead-status', [ClientController::class, 'updateLeadStatus'])
            ->name('lead-status')->middleware('can:clients.edit');
        // قبل مسارات {client} حتى لا تُقرأ bulk كمعرّف
        Route::patch('/bulk/assign', [ClientController::class, 'bulkAssign'])->name('bulk-assign')->middleware('can:clients.edit');
        Route::delete('/bulk', [ClientController::class, 'bulkDestroy'])->name('bulk-destroy')->middleware('can:clients.delete');
        Route::patch('/{client}/assign', [ClientController::class, 'assign'])
            ->name('assign')->middleware('can:clients.edit');
        Route::patch('/{client}/classification', [ClientController::class, 'updateClassification'])
            ->name('classification')->middleware('can:clients.edit');
        Route::post('/{client}/qualify', [ClientController::class, 'qualify'])
            ->name('qualify')->middleware('can:clients.edit');
        Route::delete('/{client}/qualify', [ClientController::class, 'unqualify'])
            ->name('unqualify')->middleware('can:clients.edit');
        Route::post('/{client}/workflow/complete', [ClientController::class, 'completeStage'])
            ->name('workflow.complete')->middleware('can:viewAny,App\Models\Client');
        Route::post('/{client}/workflow/visit-location', [ClientController::class, 'updateVisitLocation'])
            ->name('workflow.visit-location')->middleware('can:viewAny,App\Models\Client');
        Route::post('/{client}/workflow/visit-fee', [ClientController::class, 'recordVisitFee'])
            ->name('workflow.visit-fee')->middleware('can:viewAny,App\Models\Client');
        Route::controller(\App\Http\Controllers\InspectionCardController::class)->middleware('can:viewAny,App\Models\Client')->group(function () {
            Route::get('/{client}/inspection-card', 'show')->name('inspection-card.show');
            Route::post('/{client}/inspection-card', 'save')->name('inspection-card.save');
            Route::get('/{client}/inspection-card/pdf', 'pdf')->name('inspection-card.pdf');
        });
        Route::post('/{client}/workflow/price3d', [ClientController::class, 'recordPrice3d'])
            ->name('workflow.price3d')->middleware('can:viewAny,App\Models\Client');
        Route::post('/{client}/workflow/price3d-paid', [ClientController::class, 'payPrice3d'])
            ->name('workflow.price3d-paid')->middleware('can:viewAny,App\Models\Client');
        Route::post('/{client}/workflow/meeting', [ClientController::class, 'recordMeeting'])
            ->name('workflow.meeting')->middleware('can:viewAny,App\Models\Client');
        Route::post('/{client}/workflow/visit-free', [ClientController::class, 'waiveVisitFee'])
            ->name('workflow.visit-free')->middleware('can:viewAny,App\Models\Client');
        Route::post('/{client}/workflow/offer-sent', [ClientController::class, 'offerSent'])
            ->name('workflow.offer-sent')->middleware('can:viewAny,App\Models\Client');
        Route::post('/{client}/workflow/reassign', [ClientController::class, 'reassignStage'])
            ->name('workflow.reassign')->middleware('can:viewAny,App\Models\Client');
        Route::post('/{client}/workflow/rewind', [ClientController::class, 'rewindStage'])
            ->name('workflow.rewind')->middleware('can:viewAny,App\Models\Client');
        Route::post('/{client}/workflow/end', [ClientController::class, 'endJourney'])
            ->name('workflow.end')->middleware('can:viewAny,App\Models\Client');
        Route::post('/{client}/workflow/entry', [ClientController::class, 'enterJourney'])
            ->name('workflow.entry')->middleware('can:viewAny,App\Models\Client');
        Route::post('/{client}/workflow/start', [ClientController::class, 'startJourney'])
            ->name('workflow.start')->middleware('can:viewAny,App\Models\Client');
        Route::middleware('can:viewAny,App\Models\Client')->controller(\App\Http\Controllers\WorkflowStageController::class)->group(function () {
            Route::post('/{client}/workflow/stages', 'store')->name('workflow.stages.store');
            Route::post('/{client}/workflow/stages/order', 'reorder')->name('workflow.stages.order');
            Route::put('/{client}/workflow/stages/{key}', 'update')->name('workflow.stages.update');
            Route::delete('/{client}/workflow/stages/{key}', 'destroy')->name('workflow.stages.destroy');
        });
        Route::post('/{client}/workflow/fields', [ClientController::class, 'saveStageFields'])
            ->name('workflow.fields')->middleware('can:viewAny,App\Models\Client');
        Route::post('/{client}/workflow/note', [ClientController::class, 'storeStageNote'])
            ->name('workflow.note')->middleware('can:viewAny,App\Models\Client');
        Route::post('/{client}/activities', [ClientController::class, 'storeActivity'])
            ->name('activities.store')->middleware('can:clients.edit');
        Route::post('/{client}/notes', [ClientController::class, 'storeNote'])
            ->name('notes.store')->middleware('can:clients.edit');
        Route::put('/{client}/journey/{stage}', [ClientController::class, 'updateJourneyStage'])
            ->name('journey.update')->middleware('can:clients.edit');
        Route::controller(\App\Http\Controllers\ClientBoqController::class)->group(function () {
            Route::get('/{client}/boq', 'show')->name('boq.show')->middleware('can:viewAny,App\Models\Client');
            Route::put('/{client}/boq', 'update')->name('boq.update')->middleware('can:viewAny,App\Models\Client');
            Route::get('/{client}/boq/export', 'export')->name('boq.export')->middleware('can:viewAny,App\Models\Client');
            Route::put('/{client}/boq/columns', 'columns')->name('boq.columns')->middleware('can:viewAny,App\Models\Client');
            Route::get('/{client}/boq/guide', 'guide')->name('boq.guide')->middleware('can:viewAny,App\Models\Client');
        });
        Route::get('/{client}/export', [ClientController::class, 'exportClient'])->name('export-client')->middleware('can:clients.export');
        Route::get('/{client}', [ClientController::class, 'show'])->name('show');
        Route::get('/{client}/portal-password', [ClientController::class, 'portalPassword'])
            ->name('portal-password')
            ->middleware('can:clients.copy_portal_credentials');
        Route::get('/{client}/edit', [ClientController::class, 'edit'])->name('edit')->middleware('can:clients.edit');
        Route::put('/{client}', [ClientController::class, 'update'])->name('update')->middleware('can:clients.edit');
        Route::delete('/{client}', [ClientController::class, 'destroy'])->name('destroy')->middleware('can:clients.delete');

        // Document management
        Route::post('/{client}/documents', [ClientController::class, 'uploadDocument'])
            ->name('documents.upload')->middleware('can:uploadDocuments,client');
        Route::patch('/{client}/documents/{document}', [ClientController::class, 'updateDocument'])
            ->name('documents.update')->middleware('can:clients.edit');
        Route::post('/{client}/documents/{document}/review', [ClientController::class, 'reviewDocument'])
            ->name('documents.review')->middleware('can:viewAny,App\Models\Client');
        Route::delete('/{client}/documents/{document}', [ClientController::class, 'deleteDocument'])
            ->name('documents.delete')->middleware('can:clients.edit');

        // Soft delete operations
        Route::post('/{id}/restore', [ClientController::class, 'restore'])->name('restore')->middleware('can:clients.delete');
        Route::delete('/{id}/force-delete', [ClientController::class, 'forceDelete'])
            ->name('force-delete')->middleware('can:clients.delete');
    });

    // إدارة المشاريع: خارج «إدارة العمل»، وأسماء المسارات ثابتة (work.*)
    Route::get('work/{legacy}', function (\Illuminate\Http\Request $request, string $legacy) {
        $path = preg_replace(['#^pm/projects#', '#^pm$#', '#^pm/#', '#^projects#'], ['projects/phases', 'projects/overview', 'projects/', 'projects'], $legacy);
        $query = $request->getQueryString();

        return redirect('/'.$path.($query ? '?'.$query : ''), 301);
    })->where('legacy', '(pm|projects)(/.*)?');

    Route::name('work.')->group(function () {
        // إدارة المشاريع (صفحات قراءة)
        Route::prefix('projects')->name('pm.')->middleware('can:work.projects.view')->controller(\App\Http\Controllers\Work\ProjectManagementController::class)->group(function () {
            Route::get('overview', 'overview')->name('overview');
            Route::get('phases', 'board')->name('projects');
            Route::get('execution', 'execution')->name('execution');
            Route::get('costs', 'costs')->name('costs');
            Route::get('reports', 'reports')->name('reports');
        });

        // Projects
        Route::get('projects/export', [ProjectController::class, 'export'])->name('projects.export')->middleware('can:work.projects.export');
        Route::get('projects/import-template', [\App\Http\Controllers\Work\ProjectImportController::class, 'template'])->name('projects.import-template')->middleware('can:work.projects.create');
        Route::post('projects/import', [\App\Http\Controllers\Work\ProjectImportController::class, 'import'])->name('projects.import')->middleware('can:work.projects.create');
        Route::resource('projects', ProjectController::class)->except(['destroy'])->middleware('can:work.projects.view');
        Route::delete('projects/{project}', [ProjectController::class, 'destroy'])
            ->name('projects.destroy')->middleware('can:work.projects.delete');
        Route::patch('projects/{project}/status', [ProjectController::class, 'updateStatus'])
            ->name('projects.status.update')->middleware('can:work.projects.edit');
        Route::patch('projects/{project}/stages', [\App\Http\Controllers\Work\ProjectStageController::class, 'setState'])
            ->name('projects.stages.update')->middleware('can:work.projects.edit');
        Route::post('projects/{project}/boq/freeze', [ProjectController::class, 'freezeBoq'])
            ->name('projects.boq.freeze')->middleware('can:work.projects.boq_freeze');
        Route::patch('projects/{project}/boq/estimated-cost', [ProjectController::class, 'updateBoqCost'])
            ->name('projects.boq.estimated-cost')->middleware('can:work.projects.boq_freeze');
        Route::put('projects/{project}/design/{type}', [\App\Http\Controllers\Work\ProjectDesignController::class, 'update'])
            ->name('projects.design.update')->middleware('can:work.projects.edit')
            ->whereIn('type', array_keys(\App\Models\ProjectDesignStage::TYPES));
        Route::post('projects/{project}/design/{type}/files', [\App\Http\Controllers\Work\ProjectDesignController::class, 'upload'])
            ->name('projects.design.files')->middleware('can:work.projects.edit')
            ->whereIn('type', array_keys(\App\Models\ProjectDesignStage::TYPES));
        Route::post('projects/{project}/attachments', [ProjectController::class, 'uploadAttachment'])
            ->name('projects.attachments.upload')->middleware('can:work.projects.edit');
        Route::delete('projects/{project}/attachments/{attachment}', [ProjectController::class, 'destroyAttachment'])
            ->name('projects.attachments.destroy')->middleware('can:work.projects.edit');
        Route::get('projects/{project}/attachments/{attachment}/download', [ProjectController::class, 'downloadAttachment'])
            ->name('projects.attachments.download')->middleware('can:work.projects.view');
        Route::get('projects/{project}/attachments/{attachment}/view', [ProjectController::class, 'viewAttachment'])
            ->name('projects.attachments.view')->middleware('can:work.projects.view');

        Route::prefix('projects/{project}/chat')->name('projects.chat.')->middleware(['can:work.projects.view', 'throttle:360,1'])->group(function () {
            Route::get('messages', [ProjectChatController::class, 'index'])->name('messages.index');
            Route::post('messages', [ProjectChatController::class, 'store'])->name('messages.store');
            Route::patch('messages/{chatMessage}', [ProjectChatController::class, 'update'])->name('messages.update');
            Route::delete('messages/{chatMessage}', [ProjectChatController::class, 'destroy'])->name('messages.destroy');
            Route::post('upload', [ProjectChatController::class, 'upload'])->name('upload');
            Route::post('state', [ProjectChatController::class, 'state'])->name('state');
            Route::post('typing', [ProjectChatController::class, 'typing'])->name('typing');
        });
    });

    // Work Module
    Route::prefix('work')->name('work.')->group(function () {
        // Contracts
        Route::get('contracts/export', [ContractController::class, 'export'])->name('contracts.export')->middleware('can:work.contracts.export');
        Route::resource('contracts', ContractController::class)->middleware('can:work.contracts.view');
        Route::post('boq-contract/{client}', [\App\Http\Controllers\Work\BoqContractController::class, 'start'])->name('boq-contract.start')->middleware('can:work.contracts.view');
        Route::controller(\App\Http\Controllers\Work\BoqContractController::class)->prefix('contracts/{contract}/boq-document')->name('contracts.boq-document.')->group(function () {
            Route::get('/', 'show')->name('show')->middleware('can:work.contracts.view');
            Route::get('/preview', 'preview')->name('preview')->middleware('can:work.contracts.view');
            Route::post('/render', 'render')->name('render')->middleware('can:work.contracts.edit');
            Route::get('/pdf', 'pdf')->name('pdf')->middleware('can:work.contracts.view');
            Route::put('/', 'update')->name('update')->middleware('can:work.contracts.edit');
            Route::put('/template', 'template')->name('template')->middleware(['can:work.contracts.edit', 'can:settings.system.edit']);
            Route::post('/client-document', 'storeClientDocument')->name('client-document')->middleware('can:work.contracts.edit');
        });
        // Specific contract actions should follow the resource if they are not covered, but resource covers index, create, store, show, edit, update, destroy
        // We need to apply more granular middleware to specific resource actions if we want, but let's at least protect the base.
        // For resource, we can pass an array of middleware

        Route::post('contracts/{contract}/attachments', [ContractController::class, 'uploadAttachment'])->name('contracts.attachments.upload')->middleware('can:work.contracts.edit');
        Route::delete('contracts/{contract}/attachments/{attachment}', [ContractController::class, 'deleteAttachment'])->name('contracts.attachments.delete')->middleware('can:work.contracts.edit');
        Route::get('contracts/{contract}/attachments/{attachment}/download', [ContractController::class, 'downloadAttachment'])->name('contracts.attachments.download')->middleware('can:work.contracts.view');
        Route::get('contracts/{contract}/attachments/{attachment}/view', [ContractController::class, 'viewAttachment'])->name('contracts.attachments.view')->middleware('can:work.contracts.view');

        // Contract quick actions
        Route::get('contracts/{contract}/print', [ContractController::class, 'print'])->name('contracts.print')->middleware('can:work.contracts.view');
        Route::post('contracts/{contract}/send-email', [ContractController::class, 'sendEmail'])->name('contracts.send-email')->middleware('can:work.contracts.edit');
        Route::get('contracts/{contract}/activities', [ContractController::class, 'activities'])->name('contracts.activities')->middleware('can:work.contracts.view');
        Route::put('contracts/{contract}/payment-schedule', [ContractController::class, 'replacePaymentSchedule'])
            ->name('contracts.payment-schedule.replace')
            ->middleware('can:work.contracts.edit');

        Route::post('contracts/{contract}/activate', [ContractController::class, 'activate'])
            ->name('contracts.activate')->middleware('can:work.contracts.edit');
        Route::post('contracts/{contract}/open-project', [ContractController::class, 'openProject'])
            ->name('contracts.open-project')->middleware(['can:work.projects.create', 'can:work.contracts.view']);

        // Tasks
        Route::get('tasks/kanban', [TaskController::class, 'kanban'])->name('tasks.kanban')->middleware('can:work.tasks.view');
        Route::get('tasks/export', [TaskController::class, 'export'])->name('tasks.export')->middleware('can:work.tasks.export');
        Route::resource('tasks', TaskController::class)->except(['destroy'])->middleware('can:work.tasks.view');
        Route::post('tasks/complete-all', [TaskController::class, 'completeAll'])
            ->name('tasks.complete-all')->middleware('can:work.tasks.edit');
        Route::delete('tasks/{task}', [TaskController::class, 'destroy'])
            ->name('tasks.destroy')->middleware('can:work.tasks.delete');

        // Timesheet
        Route::get('timesheet/export', [TimesheetController::class, 'export'])->name('timesheet.export')->middleware('can:work.timesheets.export');
        Route::resource('timesheet', TimesheetController::class)->except(['destroy'])->middleware('can:work.timesheets.view');
        Route::delete('timesheet/{timesheet}', [TimesheetController::class, 'destroy'])
            ->name('timesheet.destroy')->middleware('can:work.timesheets.delete');
        Route::post('timesheet/{timesheet}/approve', [TimesheetController::class, 'approve'])
            ->name('timesheet.approve')->middleware('can:work.timesheets.view');
        Route::post('timesheet/{timesheet}/reject', [TimesheetController::class, 'reject'])
            ->name('timesheet.reject')->middleware('can:work.timesheets.view');

        // Roadmap — صلاحيات منفصلة لتطابق الـ controller والواجهة (السوبر أدمن: Gate::before).
        Route::get('roadmap', [RoadmapController::class, 'index'])->name('roadmap.index')->middleware('can:work.roadmap.view');
        Route::get('roadmap/create', [RoadmapController::class, 'create'])->name('roadmap.create')->middleware('can:work.roadmap.create');
        Route::post('roadmap', [RoadmapController::class, 'store'])->name('roadmap.store')->middleware('can:work.roadmap.create');
        Route::get('roadmap/{roadmap}', [RoadmapController::class, 'show'])->name('roadmap.show')->middleware('can:work.roadmap.view');
        Route::get('roadmap/{roadmap}/edit', [RoadmapController::class, 'edit'])->name('roadmap.edit')->middleware('can:work.roadmap.edit');
        Route::put('roadmap/{roadmap}', [RoadmapController::class, 'update'])->name('roadmap.update')->middleware('can:work.roadmap.edit');
        Route::delete('roadmap/{roadmap}', [RoadmapController::class, 'destroy'])->name('roadmap.destroy')->middleware('can:work.roadmap.delete');

        // Roadmap Phases
        Route::post('roadmap/{roadmap}/phases', [RoadmapPhaseController::class, 'store'])
            ->name('roadmap.phases.store')->middleware('can:work.roadmap.edit');
        Route::put('roadmap/{roadmap}/phases/{phase}', [RoadmapPhaseController::class, 'update'])
            ->name('roadmap.phases.update')->middleware('can:work.roadmap.edit');
        Route::delete('roadmap/{roadmap}/phases/{phase}', [RoadmapPhaseController::class, 'destroy'])
            ->name('roadmap.phases.destroy')->middleware('can:work.roadmap.edit');

        // Roadmap Tasks
        Route::post('roadmap/{roadmap}/tasks', [RoadmapTaskController::class, 'store'])
            ->name('roadmap.tasks.store')->middleware('can:work.roadmap.edit');
        Route::put('roadmap/{roadmap}/tasks/{task}', [RoadmapTaskController::class, 'update'])
            ->name('roadmap.tasks.update')->middleware('can:work.roadmap.edit');
        Route::delete('roadmap/{roadmap}/tasks/{task}', [RoadmapTaskController::class, 'destroy'])
            ->name('roadmap.tasks.destroy')->middleware('can:work.roadmap.delete');
        Route::post('roadmap/{roadmap}/tasks/{task}/assign', [RoadmapTaskController::class, 'assign'])
            ->name('roadmap.tasks.assign')->middleware('can:work.roadmap.edit');
        Route::delete('roadmap/{roadmap}/tasks/{task}/unassign/{user}', [RoadmapTaskController::class, 'unassign'])
            ->name('roadmap.tasks.unassign')->middleware('can:work.roadmap.edit');
    });

    // API Routes for Task operations
    Route::prefix('api/tasks/{task}')->name('api.tasks.')->group(function () {
        // Subtasks
        Route::post('/subtasks', [TaskController::class, 'storeSubtask'])->name('subtasks.store')->middleware('can:work.tasks.create');
        Route::put('/subtasks/{subtask}', [TaskController::class, 'updateSubtask'])->name('subtasks.update')->middleware('can:work.tasks.edit');
        Route::delete('/subtasks/{subtask}', [TaskController::class, 'deleteSubtask'])->name('subtasks.delete')->middleware('can:work.tasks.delete');
        Route::post('/subtasks/{subtask}/toggle', [TaskController::class, 'toggleSubtask'])->name('subtasks.toggle')->middleware('can:work.tasks.edit');
        Route::post('/subtasks/{subtask}/attachments', [TaskController::class, 'uploadSubtaskAttachment'])->name('subtasks.attachments.upload')->middleware('can:work.tasks.edit');
        Route::delete('/subtasks/{subtask}/attachments/{attachment}', [TaskController::class, 'deleteSubtaskAttachment'])->name('subtasks.attachments.delete')->middleware('can:work.tasks.edit');
        Route::get('/subtasks/{subtask}/attachments/{attachment}/download', [TaskController::class, 'downloadSubtaskAttachment'])->name('subtasks.attachments.download')->middleware('can:work.tasks.view');
        Route::get('/subtasks/{subtask}/attachments/{attachment}/view', [TaskController::class, 'viewSubtaskAttachment'])->name('subtasks.attachments.view')->middleware('can:work.tasks.view');

        // Comments (شات واتساب: مرفقات، صوت، موقع، صورة، فيديو)
        Route::post('/comments', [TaskController::class, 'storeComment'])->name('comments.store')->middleware('can:work.tasks.view');
        Route::put('/comments/{comment}', [TaskController::class, 'updateComment'])->name('comments.update')->middleware('can:work.tasks.view');
        Route::delete('/comments/{comment}', [TaskController::class, 'deleteComment'])->name('comments.delete')->middleware('can:work.tasks.view');
        Route::get('/comments/{comment}/attachments/{commentAttachment}/download', [TaskController::class, 'downloadCommentAttachment'])->name('comments.attachments.download')->middleware('can:work.tasks.view');
        Route::get('/comments/{comment}/attachments/{commentAttachment}/view', [TaskController::class, 'viewCommentAttachment'])->name('comments.attachments.view')->middleware('can:work.tasks.view');

        // Attachments
        Route::post('/attachments', [TaskController::class, 'uploadAttachment'])->name('attachments.upload')->middleware('can:work.tasks.edit');
        Route::delete('/attachments/{attachment}', [TaskController::class, 'deleteAttachment'])->name('attachments.delete')->middleware('can:work.tasks.edit');
        Route::get('/attachments/{attachment}/download', [TaskController::class, 'downloadAttachment'])->name('attachments.download')->middleware('can:work.tasks.view');
        Route::get('/attachments/{attachment}/view', [TaskController::class, 'viewAttachment'])->name('attachments.view')->middleware('can:work.tasks.view');
        Route::post('/attachments/{attachment}/toggle-completion', [TaskController::class, 'toggleAttachmentCompletion'])->name('attachments.toggle-completion')->middleware('can:work.tasks.edit');

        // Task status
        Route::post('/toggle-completion', [TaskController::class, 'toggleTaskCompletion'])->name('toggle-completion')->middleware('can:work.tasks.edit');

        // Tags
        Route::post('/tags', [TaskController::class, 'attachTag'])->name('tags.attach')->middleware('can:work.tasks.edit');
        Route::delete('/tags/{tag}', [TaskController::class, 'detachTag'])->name('tags.detach')->middleware('can:work.tasks.edit');

        // Dependencies
        Route::post('/dependencies', [TaskController::class, 'addDependency'])->name('dependencies.add')->middleware('can:work.tasks.edit');
        Route::delete('/dependencies/{dependency}', [TaskController::class, 'removeDependency'])->name('dependencies.remove')->middleware('can:work.tasks.edit');
    });

    // HR Module
    Route::prefix('hr')->name('hr.')->middleware(['auth:web', \App\Http\Middleware\StayOnHrSettings::class])->group(function () {
        require __DIR__.'/hr_recruitment.php';
        require __DIR__.'/hr_settings.php';
        require __DIR__.'/hr_adjustments.php';
        require __DIR__.'/hr_overtime.php';
        require __DIR__.'/hr_work_sites.php';
        require __DIR__.'/hr_insurance.php';
        require __DIR__.'/hr_training_penalties.php';

        Route::get('/reports', [\App\Http\Controllers\HR\HrReportController::class, 'index'])->name('reports.index')->middleware('can:hr.reports.view');
        Route::get('/reports/export', [\App\Http\Controllers\HR\HrReportController::class, 'export'])->name('reports.export')->middleware('can:hr.reports.view');

        // HR Dashboard
        Route::get('/', [HRController::class, 'index'])->name('index')->middleware('can:hr.dashboard.view');
        Route::get('/dashboard-data', [HRController::class, 'getDashboardData'])->name('dashboard-data')->middleware('can:hr.dashboard.view');
        Route::get('/user/{userId}/data', [HRController::class, 'getUserData'])->name('user-data')
            ->middleware('can:hr.employees.view');
        Route::get('/statistics', [HRController::class, 'getStatistics'])->name('statistics')->middleware('can:hr.dashboard.view');
        Route::get('/recent-activities', [HRController::class, 'getRecentActivities'])->name('recent-activities')->middleware('can:hr.dashboard.view');
        Route::get('/top-performers', [HRController::class, 'getTopPerformers'])->name('top-performers')->middleware('can:hr.dashboard.view');
        Route::post('/export-report', [HRController::class, 'exportReport'])->name('export-report')->middleware('can:hr.reports.view');
        Route::get('/health-check', [HRController::class, 'healthCheck'])->name('health-check')->middleware('can:hr.dashboard.view');

        // Language switching
        Route::post('language/set', function (Request $request) {
            $language = $request->input('language', 'en');
            $internationalizationService = app(\App\Services\HR\InternationalizationService::class);

            if ($internationalizationService->setLanguage($language)) {
                return response()->json([
                    'success' => true,
                    'language' => $language,
                    'message' => 'Language changed successfully',
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Unsupported language',
            ], 422);
        })->name('language.set');

        Route::get('language/current', function () {
            $internationalizationService = app(\App\Services\HR\InternationalizationService::class);

            return response()->json([
                'current_language' => $internationalizationService->getCurrentLanguage(),
                'supported_languages' => $internationalizationService->getSupportedLanguages(),
                'is_rtl' => $internationalizationService->isRTL(),
                'translations' => $internationalizationService->getHRTranslations(),
            ]);
        })->name('language.current');

        // File Management
        Route::post('files/upload', [FileController::class, 'upload'])->name('files.upload');
        Route::get('files/download/{filePath}', [FileController::class, 'download'])
            ->where('filePath', '.*')
            ->name('files.download');
        Route::get('files/info/{filePath}', [FileController::class, 'info'])
            ->where('filePath', '.*')
            ->name('files.info');
        Route::delete('files/{filePath}', [FileController::class, 'delete'])
            ->where('filePath', '.*')
            ->middleware('can:hr.employees.delete')
            ->name('files.delete');
        Route::get('files/statistics', [FileController::class, 'statistics'])
            ->middleware('can:hr.employees.view')
            ->name('files.statistics');
        Route::post('files/cleanup', [FileController::class, 'cleanup'])
            ->middleware('can:hr.employees.delete')
            ->name('files.cleanup');

        // Employees
        Route::get('employees/export', [EmployeeController::class, 'export'])->name('employees.export')->middleware('can:hr.employees.export');
        Route::get('employees/import/template', [EmployeeController::class, 'downloadTemplate'])->name('employees.import.template')->middleware('can:hr.employees.view');
        Route::post('employees/import', [EmployeeController::class, 'import'])->name('employees.import')->middleware('can:hr.employees.create');
        // destroy: يتطلب صلاحية الحذف صراحةً (لا يكفي hr.employees.view) — يطابق authorize() في الكنترولر ويمنع التناقض مع Ziggy/Inertia
        Route::resource('employees', EmployeeController::class)->middleware('can:hr.employees.view')->except(['destroy']);
        Route::delete('employees/{employee}', [EmployeeController::class, 'destroy'])
            ->name('employees.destroy')
            ->middleware(['can:hr.employees.view', 'can:hr.employees.delete']);
        Route::post('employees/{employee}/terminate', [EmployeeController::class, 'terminate'])->name('employees.terminate')->middleware('can:hr.employees.delete');
        Route::post('employees/{employee}/reactivate', [EmployeeController::class, 'reactivate'])->name('employees.reactivate')->middleware('can:hr.employees.edit');

        // Employee Documents (بطاقة، جواز، عقد...) — تخزين خاص وتقديم مصرّح به فقط
        Route::post('employees/{employee}/documents', [EmployeeDocumentController::class, 'store'])->name('employees.documents.store')->middleware('can:hr.employees.edit');
        Route::get('employees/{employee}/documents/{document}/view', [EmployeeDocumentController::class, 'view'])->name('employees.documents.view')->middleware('can:hr.employees.view');
        Route::get('employees/{employee}/documents/{document}/download', [EmployeeDocumentController::class, 'download'])->name('employees.documents.download')->middleware('can:hr.employees.view');
        Route::delete('employees/{employee}/documents/{document}', [EmployeeDocumentController::class, 'destroy'])->name('employees.documents.destroy')->middleware('can:hr.employees.edit');

        // Departments
        Route::get('departments/export', [DepartmentController::class, 'export'])->name('departments.export')->middleware('can:hr.departments.view');
        Route::resource('departments', DepartmentController::class)->middleware('can:hr.departments.view');

        // Designations
        Route::get('designations/export', [DesignationController::class, 'export'])->name('designations.export')->middleware('can:hr.designations.export');
        Route::resource('designations', DesignationController::class)->middleware('can:hr.designations.view');

        // Shifts
        Route::get('shifts/export', [ShiftController::class, 'export'])->name('shifts.export')->middleware('can:hr.shifts.view');
        Route::resource('shifts', ShiftController::class)->middleware('can:hr.shifts.view');
        Route::post('shifts/{shift}/assign-employee', [ShiftController::class, 'assignEmployee'])->name('shifts.assign-employee')->middleware('can:hr.shifts.edit');
        Route::post('shifts/{shift}/remove-employee', [ShiftController::class, 'removeEmployee'])->name('shifts.remove-employee')->middleware('can:hr.shifts.edit');
        Route::get('shifts/{shift}/available-employees', [ShiftController::class, 'getAvailableEmployees'])->name('shifts.available-employees')->middleware('can:hr.shifts.view');
        Route::get('shifts/{shift}/assignments', [ShiftController::class, 'getAssignments'])->name('shifts.assignments')->middleware('can:hr.shifts.view');
        Route::put('shifts/{shift}/assignments/{assignment}', [ShiftController::class, 'updateAssignment'])->name('shifts.update-assignment')->middleware('can:hr.shifts.edit');
        Route::get('shifts/{shift}/statistics', [ShiftController::class, 'getStatistics'])->name('shifts.statistics')->middleware('can:hr.shifts.view');

        // Leaves
        Route::get('leaves/balance', [LeaveController::class, 'getBalance'])->name('leaves.balance')->middleware('can:hr.leaves.view');
        Route::get('leaves/calendar', [LeaveController::class, 'calendar'])->name('leaves.calendar')->middleware('can:hr.leaves.view');
        Route::get('leaves/statistics', [LeaveController::class, 'statistics'])->name('leaves.statistics')->middleware('can:hr.leaves.view');
        Route::post('leaves/initialize-balances', [LeaveController::class, 'initializeBalances'])->name('leaves.initialize-balances')->middleware('can:hr.leaves.create');
        Route::post('leaves/carry-forward', [LeaveController::class, 'carryForward'])->name('leaves.carry-forward')->middleware('can:hr.leaves.create');
        Route::get('leaves/export', [LeaveController::class, 'export'])->name('leaves.export')->middleware('can:hr.leaves.export');
        Route::resource('leaves', LeaveController::class)->parameters(['leaves' => 'leave'])->middleware('can:hr.leaves.view');
        Route::post('leaves/bulk-approve', [LeaveController::class, 'bulkApprove'])->name('leaves.bulk-approve')->middleware('can:hr.leaves.view');
        Route::post('leaves/bulk-reject', [LeaveController::class, 'bulkReject'])->name('leaves.bulk-reject')->middleware('can:hr.leaves.view');
        Route::post('leaves/{leave}/approve', [LeaveController::class, 'approve'])->name('leaves.approve')->middleware('can:hr.leaves.approve');
        Route::post('leaves/{leave}/reject', [LeaveController::class, 'reject'])->name('leaves.reject')->middleware('can:hr.leaves.approve');
        Route::post('leaves/{leave}/manager-approve', [LeaveController::class, 'managerApprove'])->name('leaves.manager-approve')->middleware('can:hr.leaves.view');
        Route::post('leaves/{leave}/manager-reject', [LeaveController::class, 'managerReject'])->name('leaves.manager-reject')->middleware('can:hr.leaves.view');
        Route::post('leaves/{leave}/cancel', [LeaveController::class, 'cancel'])->name('leaves.cancel')->middleware('can:hr.leaves.edit');
        Route::get('leaves/{leave}/download-attachment', [LeaveController::class, 'downloadAttachment'])->name('leaves.download-attachment')->middleware('can:hr.leaves.view');

        // Attendance
        Route::get('attendance/calendar', [AttendanceController::class, 'calendar'])->name('attendance.calendar')->middleware('can:hr.attendance.view');
        Route::get('attendance/statistics', [AttendanceController::class, 'statistics'])->name('attendance.statistics')->middleware('can:hr.attendance.view');
        Route::get('attendance/incomplete', [AttendanceController::class, 'incomplete'])->name('attendance.incomplete')->middleware('can:hr.attendance.view');
        Route::get('attendance/today/status', [AttendanceController::class, 'todayStatus'])->name('attendance.today-status')->middleware('can:hr.attendance.view');
        Route::get('attendance/today/summary', [AttendanceController::class, 'todaySummary'])->name('attendance.today-summary')->middleware('can:hr.attendance.view');
        Route::post('attendance/check-in', [AttendanceController::class, 'checkIn'])->name('attendance.check-in')->middleware('attendance.checkin_or_create');
        Route::post('attendance/check-out', [AttendanceController::class, 'checkOut'])->name('attendance.check-out')->middleware('attendance.checkin_or_create');
        Route::post('attendance/bulk-complete', [AttendanceController::class, 'bulkCompleteAttendance'])->name('attendance.bulk-complete')->middleware('can:hr.attendance.edit');
        Route::match(['get', 'post'], 'attendance/export', [AttendanceController::class, 'export'])->name('attendance.export')->middleware('can:hr.attendance.view');
        Route::get('attendance/live-map', [AttendanceController::class, 'liveMap'])->name('attendance.live-map')->middleware('can:hr.attendance.view');
        Route::get('attendance/live-map-data', [AttendanceController::class, 'liveMapData'])->name('attendance.live-map-data')->middleware('can:hr.attendance.view');
        Route::resource('attendance', AttendanceController::class)->whereNumber('attendance')->middleware('can:hr.attendance.view');

        // Attendance Correction Requests
        Route::get('attendance/correction-requests', [AttendanceController::class, 'correctionRequests'])->name('attendance.correction-requests')->middleware('can:hr.attendance.edit');
        Route::get('attendance/correction-requests/create', [AttendanceController::class, 'createCorrectionRequest'])->name('attendance.correction-requests.create')->middleware('attendance.checkin_or_create');
        Route::post('attendance/correction-request', [AttendanceController::class, 'submitCorrectionRequest'])->name('attendance.correction-request')->middleware('attendance.checkin_or_create');
        Route::post('attendance/correction-requests/bulk-approve', [AttendanceController::class, 'bulkApproveCorrectionRequests'])->name('attendance.correction-requests.bulk-approve')->middleware('can:hr.attendance.edit');
        Route::post('attendance/correction-requests/bulk-reject', [AttendanceController::class, 'bulkRejectCorrectionRequests'])->name('attendance.correction-requests.bulk-reject')->middleware('can:hr.attendance.edit');
        Route::post('attendance/correction-requests/{attendanceRequest}/approve', [AttendanceController::class, 'approveCorrectionRequest'])->name('attendance.correction-requests.approve')->middleware('can:hr.attendance.edit');
        Route::post('attendance/correction-requests/{attendanceRequest}/reject', [AttendanceController::class, 'rejectCorrectionRequest'])->name('attendance.correction-requests.reject')->middleware('can:hr.attendance.edit');

        // أنواع التقدير (إعدادات الحوافز)
        Route::get('award-types', [AwardTypeController::class, 'index'])->name('award-types.index')->middleware('can:hr.appreciations.view');
        Route::post('award-types', [AwardTypeController::class, 'store'])->name('award-types.store')->middleware('can:hr.appreciations.create');
        Route::put('award-types/{award_type}', [AwardTypeController::class, 'update'])->name('award-types.update')->middleware('can:hr.appreciations.edit');
        Route::delete('award-types/{award_type}', [AwardTypeController::class, 'destroy'])->name('award-types.destroy')->middleware('can:hr.appreciations.edit');

        // Appreciations and Performance (مسارات ثابتة تحت /appreciations/ قبل الـ resource)
        Route::get('appreciations/employee-context', [AppreciationController::class, 'employeeContext'])->name('appreciations.employee-context')->middleware('can:hr.appreciations.create');
        Route::get('appreciations/statistics', [AppreciationController::class, 'statistics'])->name('appreciations.statistics')->middleware('can:hr.appreciations.view');
        Route::get('appreciations/performance', [AppreciationController::class, 'performance'])->name('appreciations.performance')->middleware('can:hr.performance.view');
        Route::get('appreciations/top-performers', [AppreciationController::class, 'topPerformers'])->name('appreciations.top-performers')->middleware('can:hr.appreciations.view');
        Route::post('appreciations/calculate-performance', [AppreciationController::class, 'calculatePerformanceMetrics'])->name('appreciations.calculate-performance')->middleware('can:hr.performance.manage');
        Route::resource('appreciations', AppreciationController::class)->middleware('can:hr.appreciations.view');
        Route::get('appreciations-board', [AppreciationController::class, 'board'])->name('appreciations.board')->middleware('can:hr.appreciations.view');
        Route::get('appreciations/{appreciation}/download-certificate', [AppreciationController::class, 'downloadCertificate'])->name('appreciations.download-certificate')->middleware('can:hr.appreciations.view');

        // Permission Requests
        Route::resource('permission-requests', PermissionRequestController::class)->whereNumber('permission_request')->middleware('can:hr.permission_requests.view');
        Route::post('permission-requests/{permissionRequest}/approve', [PermissionRequestController::class, 'approve'])->name('permission-requests.approve')->middleware('can:hr.permission_requests.approve');
        Route::post('permission-requests/{permissionRequest}/reject', [PermissionRequestController::class, 'reject'])->name('permission-requests.reject')->middleware('can:hr.permission_requests.approve');
        Route::post('permission-requests/{permissionRequest}/cancel', [PermissionRequestController::class, 'cancel'])->name('permission-requests.cancel')->middleware('can:hr.permission_requests.view');
        Route::get('permission-requests/statistics', [PermissionRequestController::class, 'statistics'])->name('permission-requests.statistics')->middleware('can:hr.permission_requests.view');
        Route::get('permission-requests/pending', [PermissionRequestController::class, 'pending'])->name('permission-requests.pending')->middleware('can:hr.permission_requests.approve');
        Route::get('permission-requests/{permissionRequest}/download-attachment', [PermissionRequestController::class, 'downloadAttachment'])->name('permission-requests.download-attachment')->middleware('can:hr.permission_requests.view');
        Route::post('permission-requests/bulk-approve', [PermissionRequestController::class, 'bulkApprove'])->name('permission-requests.bulk-approve')->middleware('can:hr.permission_requests.approve');
        Route::post('permission-requests/bulk-reject', [PermissionRequestController::class, 'bulkReject'])->name('permission-requests.bulk-reject')->middleware('can:hr.permission_requests.approve');
        Route::get('permission-request-types', [PermissionRequestController::class, 'types'])->name('permission-request-types')->middleware('can:hr.permission_requests.view');

        // Short Leave Requests (Ozunat)
        Route::resource('short-leave-requests', ShortLeaveRequestController::class)->middleware('can:hr.short_leave.view');
        Route::post('short-leave-requests/bulk-approve', [ShortLeaveRequestController::class, 'bulkApprove'])->name('short-leave-requests.bulk-approve')->middleware('can:hr.short_leave.approve');
        Route::post('short-leave-requests/bulk-reject', [ShortLeaveRequestController::class, 'bulkReject'])->name('short-leave-requests.bulk-reject')->middleware('can:hr.short_leave.approve');
        Route::post('short-leave-requests/{shortLeaveRequest}/approve-hr', [ShortLeaveRequestController::class, 'approveByHR'])->name('short-leave-requests.approve-hr')->middleware('can:hr.short_leave.approve');
        Route::post('short-leave-requests/{shortLeaveRequest}/reject-hr', [ShortLeaveRequestController::class, 'rejectByHR'])->name('short-leave-requests.reject-hr')->middleware('can:hr.short_leave.approve');
        Route::post('short-leave-requests/{shortLeaveRequest}/approve-admin', [ShortLeaveRequestController::class, 'approveByAdmin'])->name('short-leave-requests.approve-admin')->middleware('can:hr.short_leave.approve');
        Route::post('short-leave-requests/{shortLeaveRequest}/reject-admin', [ShortLeaveRequestController::class, 'rejectByAdmin'])->name('short-leave-requests.reject-admin')->middleware('can:hr.short_leave.approve');
        Route::get('short-leave-requests/pending/hr-review', [ShortLeaveRequestController::class, 'pendingHRReview'])->name('short-leave-requests.pending-hr')->middleware('can:hr.short_leave.approve');
        Route::get('short-leave-requests/pending/admin-review', [ShortLeaveRequestController::class, 'pendingAdminReview'])->name('short-leave-requests.pending-admin')->middleware('can:hr.short_leave.approve');

        // Salary Advance Requests (Salaf)
        Route::resource('salary-advance-requests', SalaryAdvanceRequestController::class)->middleware('can:hr.salary_advance.view');
        Route::post('salary-advance-requests/bulk-approve', [SalaryAdvanceRequestController::class, 'bulkApprove'])->name('salary-advance-requests.bulk-approve')->middleware('can:hr.salary_advance.approve');
        Route::post('salary-advance-requests/bulk-reject', [SalaryAdvanceRequestController::class, 'bulkReject'])->name('salary-advance-requests.bulk-reject')->middleware('can:hr.salary_advance.approve');
        Route::post('salary-advance-requests/{salaryAdvanceRequest}/approve-hr', [SalaryAdvanceRequestController::class, 'approveByHR'])->name('salary-advance-requests.approve-hr')->middleware('can:hr.salary_advance.approve');
        Route::post('salary-advance-requests/{salaryAdvanceRequest}/reject-hr', [SalaryAdvanceRequestController::class, 'rejectByHR'])->name('salary-advance-requests.reject-hr')->middleware('can:hr.salary_advance.approve');
        Route::post('salary-advance-requests/{salaryAdvanceRequest}/approve-admin', [SalaryAdvanceRequestController::class, 'approveByAdmin'])->name('salary-advance-requests.approve-admin')->middleware('can:hr.salary_advance.approve');
        Route::post('salary-advance-requests/{salaryAdvanceRequest}/reject-admin', [SalaryAdvanceRequestController::class, 'rejectByAdmin'])->name('salary-advance-requests.reject-admin')->middleware('can:hr.salary_advance.approve');
        Route::post('salary-advance-requests/{salaryAdvanceRequest}/disburse', [SalaryAdvanceRequestController::class, 'markAsDisbursed'])->name('salary-advance-requests.disburse')->middleware('can:hr.salary_advance.approve');
        Route::post('salary-advance-requests/{salaryAdvanceRequest}/repayment', [SalaryAdvanceRequestController::class, 'processRepayment'])->name('salary-advance-requests.repayment')->middleware('can:hr.salary_advance.approve');
        Route::post('salary-advance-requests/{salaryAdvanceRequest}/postpone', [SalaryAdvanceRequestController::class, 'postpone'])->name('salary-advance-requests.postpone')->middleware('can:hr.salary_advance.approve');
        Route::delete('salary-advance-requests/{salaryAdvanceRequest}/postpone', [SalaryAdvanceRequestController::class, 'unpostpone'])->name('salary-advance-requests.unpostpone')->middleware('can:hr.salary_advance.approve');
        Route::post('salary-advance-requests/{salaryAdvanceRequest}/postpone-request', [SalaryAdvanceRequestController::class, 'requestPostpone'])->name('salary-advance-requests.postpone-request')->middleware('can:hr.salary_advance.view');
        Route::post('salary-advance-requests/{salaryAdvanceRequest}/postponements/{postponement}/approve', [SalaryAdvanceRequestController::class, 'approvePostpone'])->name('salary-advance-requests.postponements.approve')->middleware('can:hr.salary_advance.approve');
        Route::post('salary-advance-requests/{salaryAdvanceRequest}/postponements/{postponement}/reject', [SalaryAdvanceRequestController::class, 'rejectPostpone'])->name('salary-advance-requests.postponements.reject')->middleware('can:hr.salary_advance.approve');
        Route::get('salary-advance-requests/pending/hr-review', [SalaryAdvanceRequestController::class, 'pendingHRReview'])->name('salary-advance-requests.pending-hr')->middleware('can:hr.salary_advance.approve');
        Route::get('salary-advance-requests/pending/admin-review', [SalaryAdvanceRequestController::class, 'pendingAdminReview'])->name('salary-advance-requests.pending-admin')->middleware('can:hr.salary_advance.approve');
        Route::get('salary-advance-requests/disbursed/tracking', [SalaryAdvanceRequestController::class, 'disbursedRequests'])->name('salary-advance-requests.disbursed')->middleware('can:hr.salary_advance.approve');

        // Salaries
        // Put specific routes before resource to avoid conflicts
        Route::get('salaries/export', [SalaryController::class, 'export'])->name('salaries.export')->middleware('can:hr.salaries.export');
        Route::get('salaries/inventory/export', [SalaryController::class, 'exportInventory'])->name('salaries.inventory.export')->middleware('can:hr.salaries.export');
        Route::get('salaries/inventory', [SalaryController::class, 'inventory'])->name('salaries.inventory')->middleware('can:hr.salaries.view');
        Route::post('salaries/generate', [SalaryController::class, 'generateMissing'])->name('salaries.generate')->middleware('can:hr.salaries.create');
        Route::post('salaries/calculate-preview', [SalaryController::class, 'calculatePreview'])->name('salaries.calculate-preview')->middleware('can:hr.salaries.create');
        Route::post('salaries/calculate', [SalaryController::class, 'calculate'])->name('salaries.calculate')->middleware('can:hr.salaries.create');
        Route::post('salaries/bulk-calculate', [SalaryController::class, 'bulkCalculate'])->name('salaries.bulk-calculate')->middleware('can:hr.salaries.create');
        Route::get('salaries/user/{user}/history', [SalaryController::class, 'userHistory'])->name('salaries.user-history')->middleware('can:hr.salaries.view');
        Route::get('salaries/department/{department}/summary', [SalaryController::class, 'departmentSummary'])->name('salaries.department-summary')->middleware('can:hr.salaries.view_all');
        Route::post('salaries/bulk-approve', [SalaryController::class, 'bulkApprove'])->name('salaries.bulk-approve')->middleware('can:hr.salaries.approve');
        Route::post('salaries/bulk-mark-as-paid', [SalaryController::class, 'bulkMarkAsPaid'])->name('salaries.bulk-mark-as-paid')->middleware('can:hr.salaries.approve');
        Route::resource('salaries', SalaryController::class)->middleware('can:hr.salaries.view');
        Route::post('salaries/{salary}/approve', [SalaryController::class, 'approve'])->name('salaries.approve')->middleware('can:hr.salaries.approve');
        Route::post('salaries/{salary}/mark-as-paid', [SalaryController::class, 'markAsPaid'])->name('salaries.mark-as-paid')->middleware('can:hr.salaries.approve');
        Route::post('salaries/{salary}/cancel', [SalaryController::class, 'cancel'])->name('salaries.cancel')->middleware('can:hr.salaries.delete');

        // قوالب سكيما المرتبات (بدلات، حوافز، قواعد خصم) — عدة قوالب + افتراضي
        Route::get('payroll-schema', [\App\Http\Controllers\HR\PayrollSchemaController::class, 'index'])->name('payroll-schema.index')->middleware('can:hr.salaries.view_all');
        Route::post('payroll-schema', [\App\Http\Controllers\HR\PayrollSchemaController::class, 'store'])->name('payroll-schema.store')->middleware('can:hr.salaries.view_all');
        Route::put('payroll-schema/{payrollSchema}', [\App\Http\Controllers\HR\PayrollSchemaController::class, 'update'])->name('payroll-schema.update')->middleware('can:hr.salaries.view_all');
        Route::delete('payroll-schema/{payrollSchema}', [\App\Http\Controllers\HR\PayrollSchemaController::class, 'destroy'])->name('payroll-schema.destroy')->middleware('can:hr.salaries.view_all');
        Route::post('payroll-schema/{payrollSchema}/set-default', [\App\Http\Controllers\HR\PayrollSchemaController::class, 'setDefault'])->name('payroll-schema.set-default')->middleware('can:hr.salaries.view_all');

        // User Access Management
        Route::get('user-access/{user}/edit', [UserAccessController::class, 'edit'])->name('user-access.edit')->middleware('can:settings.roles.edit');
        Route::put('user-access/{user}', [UserAccessController::class, 'update'])->name('user-access.update')->middleware('can:settings.roles.edit');
    });

    // Test route for debugging admin access — only in local
    if (app()->environment('local')) {
        Route::get('/test-admin', function () {
            $user = auth()->user();

            return response()->json([
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'has_admin_role' => $user->hasRole('admin'),
                    'has_hr_manager_role' => $user->hasRole('hr_manager'),
                    'has_employee_role' => $user->hasRole('employee'),
                    'is_admin' => $user->isAdmin(),
                ] : null,
                'authenticated' => auth()->check(),
            ]);
        })->name('test-admin');
    }

    // Finance Module — all routes require appropriate can: permission
    Route::prefix('finance')->name('finance.')->middleware(['finance.mutations', 'finance.branch'])->group(function () {
        // AI CFO — يسمح بصلاحية لوحة المالية أو أدوات الذكاء الاصطناعي
        Route::middleware('allow.ai_cfo')->group(function () {
            Route::get('ai-cfo', [App\Http\Controllers\Finance\AICfoController::class, 'index'])->name('ai-cfo.index');
            Route::get('ai-cfo/alerts', [App\Http\Controllers\Finance\AICfoController::class, 'alerts'])->name('ai-cfo.alerts');
            Route::get('ai-cfo/export', [App\Http\Controllers\Finance\AICfoController::class, 'export'])->name('ai-cfo.export')->middleware('can:finance.reports.view');
            Route::post('ai-cfo/clear-cache', [App\Http\Controllers\Finance\AICfoController::class, 'clearCache'])->name('ai-cfo.clear-cache');
        });

        Route::middleware('can:finance.dashboard.view')->group(function () {
            Route::get('/', [App\Http\Controllers\Finance\DashboardController::class, 'index'])->name('index');

            Route::get('chart-of-accounts/import/template', [App\Http\Controllers\Finance\ChartOfAccountController::class, 'importTemplate'])
                ->name('chart-of-accounts.import-template')->middleware('can:finance.chart_of_accounts.create');
            Route::post('chart-of-accounts/import', [App\Http\Controllers\Finance\ChartOfAccountController::class, 'import'])
                ->name('chart-of-accounts.import')->middleware('can:finance.chart_of_accounts.create');
            Route::get('chart-of-accounts/export', [App\Http\Controllers\Finance\ChartOfAccountController::class, 'export'])
                ->name('chart-of-accounts.export')->middleware('can:finance.chart_of_accounts.view');
            Route::get('chart-of-accounts/log', [App\Http\Controllers\Finance\ChartOfAccountController::class, 'log'])
                ->name('chart-of-accounts.log')->middleware('can:finance.chart_of_accounts.view');
            Route::resource('chart-of-accounts', App\Http\Controllers\Finance\ChartOfAccountController::class)
                ->middleware('can:finance.chart_of_accounts.view');
            Route::patch('chart-of-accounts/{chartOfAccount}/parent', [App\Http\Controllers\Finance\ChartOfAccountController::class, 'move'])
                ->name('chart-of-accounts.move')->middleware('can:finance.chart_of_accounts.edit');
            Route::post('chart-of-accounts/boq-accounts', [App\Http\Controllers\Finance\AccountAnalysisController::class, 'createBoqAccounts'])
                ->name('chart-of-accounts.boq-accounts')->middleware('can:finance.chart_of_accounts.create');
            Route::post('chart-of-accounts/{chartOfAccount}/analyses', [App\Http\Controllers\Finance\AccountAnalysisController::class, 'store'])
                ->name('chart-of-accounts.analyses.store')->middleware('can:finance.chart_of_accounts.edit');
            Route::post('chart-of-accounts/{chartOfAccount}/analyses/from-boq', [App\Http\Controllers\Finance\AccountAnalysisController::class, 'importFromBoq'])
                ->name('chart-of-accounts.analyses.from-boq')->middleware('can:finance.chart_of_accounts.edit');
            Route::patch('chart-of-accounts/{chartOfAccount}/analyses/{analysis}', [App\Http\Controllers\Finance\AccountAnalysisController::class, 'update'])
                ->name('chart-of-accounts.analyses.update')->middleware('can:finance.chart_of_accounts.edit');
            Route::delete('chart-of-accounts/{chartOfAccount}/analyses/{analysis}', [App\Http\Controllers\Finance\AccountAnalysisController::class, 'destroy'])
                ->name('chart-of-accounts.analyses.destroy')->middleware('can:finance.chart_of_accounts.edit');
            Route::resource('journal-entries', App\Http\Controllers\Finance\JournalEntryController::class)
                ->middleware('can:finance.journal_entries.view');
            Route::post('journal-entries/from-transaction', [App\Http\Controllers\Finance\JournalEntryController::class, 'createFromFinanceTransaction'])
                ->name('journal-entries.from-transaction')->middleware('can:finance.journal_entries.create');
            Route::post('journal-entries/{journalEntry}/post', [App\Http\Controllers\Finance\JournalEntryController::class, 'post'])
                ->name('journal-entries.post')->middleware('can:finance.journal_entries.edit');
            Route::post('journal-entries/{journalEntry}/approve', [App\Http\Controllers\Finance\JournalEntryController::class, 'approve'])
                ->name('journal-entries.approve')->middleware('can:finance.journal_entries.edit');
            Route::post('journal-entries/{journalEntry}/reverse', [App\Http\Controllers\Finance\JournalEntryController::class, 'reverse'])
                ->name('journal-entries.reverse')->middleware('can:finance.journal_entries.edit');

            Route::get('invoices/export', [App\Http\Controllers\Finance\InvoiceController::class, 'exportList'])->name('invoices.export-list')->middleware('can:finance.invoices.export');
            Route::get('invoices/{invoice}/export', [App\Http\Controllers\Finance\InvoiceController::class, 'export'])->name('invoices.export')->middleware('can:finance.invoices.view');
            Route::resource('invoices', App\Http\Controllers\Finance\InvoiceController::class)->middleware('can:finance.invoices.view');
            Route::post('invoices/{invoice}/attachments', [App\Http\Controllers\Finance\InvoiceController::class, 'uploadAttachment'])->name('invoices.attachments.upload')->middleware('can:finance.invoices.edit');
            Route::delete('invoices/{invoice}/attachments/{attachment}', [App\Http\Controllers\Finance\InvoiceController::class, 'deleteAttachment'])->name('invoices.attachments.delete')->middleware('can:finance.invoices.edit');
            Route::get('invoices/{invoice}/attachments/{attachment}/download', [App\Http\Controllers\Finance\InvoiceController::class, 'downloadAttachment'])->name('invoices.attachments.download')->middleware('can:finance.invoices.view');
            Route::get('invoices/{invoice}/attachments/{attachment}/view', [App\Http\Controllers\Finance\InvoiceController::class, 'viewAttachment'])->name('invoices.attachments.view')->middleware('can:finance.invoices.view');

            Route::resource('payments', App\Http\Controllers\Finance\PaymentController::class)->middleware('can:finance.payments.view');
            Route::resource('expenses', App\Http\Controllers\Finance\ExpenseController::class)->middleware('can:finance.expenses.view');
            foreach (['expenses' => ['expenses', App\Http\Controllers\Finance\ExpenseController::class], 'budgets' => ['budgets', App\Http\Controllers\Finance\BudgetController::class], 'journal-entries' => ['journal_entries', App\Http\Controllers\Finance\JournalEntryController::class]] as $path => [$slug, $controller]) {
                Route::get("{$path}/import/template", [$controller, 'importTemplate'])->name("{$path}.import-template")->middleware("can:finance.{$slug}.create");
                Route::post("{$path}/import", [$controller, 'import'])->name("{$path}.import")->middleware("can:finance.{$slug}.create");
            }
            Route::resource('bank-accounts', App\Http\Controllers\Finance\BankAccountController::class)->middleware('can:finance.bank_accounts.view');
            Route::resource('credit-notes', App\Http\Controllers\Finance\CreditNoteController::class)->middleware('can:finance.credit_notes.view');
            Route::get('credit-notes/{creditNote}/export', [App\Http\Controllers\Finance\CreditNoteController::class, 'export'])
                ->name('credit-notes.export')->middleware('can:finance.credit_notes.view');
            Route::post('credit-notes/{creditNote}/notify-client', [App\Http\Controllers\Finance\CreditNoteController::class, 'notifyClient'])
                ->name('credit-notes.notify-client')->middleware('can:finance.credit_notes.edit');
            Route::post('credit-notes/{creditNote}/apply', [App\Http\Controllers\Finance\CreditNoteController::class, 'apply'])
                ->name('credit-notes.apply')->middleware('can:finance.credit_notes.edit');
            Route::get('estimates', [App\Http\Controllers\Finance\LegacyFinanceQuoteRedirectController::class, 'estimatesIndex'])->name('estimates.index');
            Route::get('estimates/create', [App\Http\Controllers\Finance\LegacyFinanceQuoteRedirectController::class, 'estimatesCreate'])->name('estimates.create');
            Route::get('estimates/{estimate}', [App\Http\Controllers\Finance\LegacyFinanceQuoteRedirectController::class, 'estimatesShow'])->name('estimates.show');
            Route::get('estimates/{estimate}/edit', [App\Http\Controllers\Finance\LegacyFinanceQuoteRedirectController::class, 'estimatesEdit'])->name('estimates.edit');
            Route::delete('estimates/{estimate}', [App\Http\Controllers\Finance\LegacyFinanceQuoteRedirectController::class, 'estimatesDestroy'])->name('estimates.destroy');

            Route::get('proposals', [App\Http\Controllers\Finance\LegacyFinanceQuoteRedirectController::class, 'proposalsIndex'])->name('proposals.index');
            Route::get('proposals/create', [App\Http\Controllers\Finance\LegacyFinanceQuoteRedirectController::class, 'proposalsCreate'])->name('proposals.create');
            Route::get('proposals/{proposal}', [App\Http\Controllers\Finance\LegacyFinanceQuoteRedirectController::class, 'proposalsShow'])->name('proposals.show');
            Route::get('proposals/{proposal}/edit', [App\Http\Controllers\Finance\LegacyFinanceQuoteRedirectController::class, 'proposalsEdit'])->name('proposals.edit');
            Route::delete('proposals/{proposal}', [App\Http\Controllers\Finance\LegacyFinanceQuoteRedirectController::class, 'proposalsDestroy'])->name('proposals.destroy');
            Route::resource('government-invoices', App\Http\Controllers\Finance\GovernmentInvoiceController::class)->middleware('can:finance.government_invoices.view');

            // ─── Client Files (ملفات العملاء / التسويات) ───────────────────────────
            Route::resource('client-files', App\Http\Controllers\Finance\ClientFileController::class)->middleware('can:finance.client_files.view');
            Route::post('client-files/{clientFile}/entries', [App\Http\Controllers\Finance\ClientFileController::class, 'addEntry'])->name('client-files.entries.add')->middleware('can:finance.client_files.edit');
            Route::post('client-files/{clientFile}/honorarium', [App\Http\Controllers\Finance\ClientFileInvoiceController::class, 'updateHonorarium'])->name('client-files.honorarium.update');
            Route::post('client-files/{clientFile}/renewal', [App\Http\Controllers\Finance\ClientFileController::class, 'setRenewal'])->name('client-files.renewal.set')->middleware('can:finance.client_files.edit');
            Route::prefix('client-files/{clientFile}/invoices')->name('client-files.invoices.')->group(function () {
                Route::get('/', [App\Http\Controllers\Finance\ClientFileInvoiceController::class, 'index'])->name('index')->middleware('can:finance.client_files.view');
                Route::get('/create', [App\Http\Controllers\Finance\ClientFileInvoiceController::class, 'create'])->name('create')->middleware('can:finance.client_files.edit');
                Route::post('/', [App\Http\Controllers\Finance\ClientFileInvoiceController::class, 'store'])->name('store')->middleware('can:finance.client_files.edit');
                Route::put('/{invoice}', [App\Http\Controllers\Finance\ClientFileInvoiceController::class, 'update'])->name('update')->middleware('can:finance.client_files.edit');
                Route::delete('/{invoice}', [App\Http\Controllers\Finance\ClientFileInvoiceController::class, 'destroy'])->name('destroy')->middleware('can:finance.client_files.delete');
                Route::post('/{invoice}/payments', [App\Http\Controllers\Finance\ClientFileInvoiceController::class, 'storePayment'])->name('payments.store')->middleware('can:finance.client_files.edit');
                Route::delete('/{invoice}/payments/{payment}', [App\Http\Controllers\Finance\ClientFileInvoiceController::class, 'destroyPayment'])->name('payments.destroy')->middleware('can:finance.client_files.delete');
            });

            Route::resource('petty-cash', App\Http\Controllers\Finance\PettyCashController::class)->middleware('can:finance.petty_cash.view');
            Route::post('petty-cash/{pettyCash}/approve', [App\Http\Controllers\Finance\PettyCashController::class, 'approve'])->name('petty-cash.approve')->middleware('can:finance.petty_cash.approve');
            Route::post('petty-cash/{pettyCash}/reject', [App\Http\Controllers\Finance\PettyCashController::class, 'reject'])->name('petty-cash.reject')->middleware('can:finance.petty_cash.approve');
            Route::post('petty-cash/{pettyCash}/reimburse', [App\Http\Controllers\Finance\PettyCashController::class, 'reimburse'])->name('petty-cash.reimburse')->middleware('can:finance.petty_cash.edit');

            Route::resource('fiscal-periods', App\Http\Controllers\Finance\FiscalPeriodController::class)->middleware('can:finance.fiscal_periods.view');
            Route::post('fiscal-periods/{fiscalPeriod}/close', [App\Http\Controllers\Finance\FiscalPeriodController::class, 'close'])->name('fiscal-periods.close')->middleware('can:finance.fiscal_periods.close');
            Route::post('fiscal-periods/{fiscalPeriod}/reopen', [App\Http\Controllers\Finance\FiscalPeriodController::class, 'reopen'])->name('fiscal-periods.reopen')->middleware('can:finance.fiscal_periods.post_closed');
            Route::post('fiscal-years/{year}/close', [App\Http\Controllers\Finance\FiscalPeriodController::class, 'closeYear'])->name('fiscal-years.close')->middleware('can:finance.fiscal_periods.close')->whereNumber('year');
            Route::post('fiscal-years/{year}/undo-close', [App\Http\Controllers\Finance\FiscalPeriodController::class, 'undoYearClose'])->name('fiscal-years.undo-close')->middleware('can:finance.fiscal_periods.post_closed')->whereNumber('year');

            Route::resource('reconciliations', App\Http\Controllers\Finance\ReconciliationController::class)->only(['index', 'create', 'store', 'show'])->middleware('can:finance.reconciliations.view');
            Route::post('reconciliations/{reconciliation}/reconcile', [App\Http\Controllers\Finance\ReconciliationController::class, 'reconcile'])->name('reconciliations.reconcile')->middleware('can:finance.reconciliations.create');
            Route::get('reconciliations/bank/{bankAccount}/statement', [App\Http\Controllers\Finance\ReconciliationController::class, 'getBankStatement'])->name('reconciliations.bank-statement')->middleware('can:finance.reconciliations.view');
            Route::controller(App\Http\Controllers\Finance\BankStatementLineController::class)->prefix('reconciliations/{reconciliation}')->name('reconciliations.')->middleware('can:finance.reconciliations.create')->group(function () {
                Route::post('lines', 'store')->name('lines.store');
                Route::post('lines/import', 'import')->name('lines.import');
                Route::post('auto-match', 'autoMatch')->name('auto-match');
                Route::post('lines/{line}/match', 'match')->name('lines.match');
                Route::post('lines/{line}/unmatch', 'unmatch')->name('lines.unmatch');
                Route::delete('lines/{line}', 'destroy')->name('lines.destroy');
            });

            Route::resource('cost-centers', App\Http\Controllers\Finance\CostCenterController::class)->except('show')
                ->middleware('can:finance.cost_centers.view')
                ->middlewareFor(['create', 'store'], 'can:finance.cost_centers.create')
                ->middlewareFor(['edit', 'update'], 'can:finance.cost_centers.edit')
                ->middlewareFor('destroy', 'can:finance.cost_centers.delete');

            Route::get('budgets/export', [App\Http\Controllers\Finance\BudgetController::class, 'export'])->name('budgets.export')->middleware('can:finance.budgets.view');
            Route::post('budgets/{budget}/approve', [App\Http\Controllers\Finance\BudgetController::class, 'approve'])->name('budgets.approve')->middleware('can:finance.budgets.approve');
            Route::resource('budgets', App\Http\Controllers\Finance\BudgetController::class)
                ->middleware('can:finance.budgets.view')
                ->middlewareFor(['create', 'store'], 'can:finance.budgets.create')
                ->middlewareFor(['edit', 'update'], 'can:finance.budgets.edit')
                ->middlewareFor('destroy', 'can:finance.budgets.delete');

            Route::prefix('reports')->name('reports.')->middleware('can:finance.reports.view')->group(function () {
                Route::get('/', [App\Http\Controllers\Finance\DashboardController::class, 'reports'])->name('index');
                Route::get('cost-centers', [App\Http\Controllers\Finance\CostCenterController::class, 'report'])->name('cost-centers');
                Route::get('analyses', [App\Http\Controllers\Finance\AccountAnalysisController::class, 'report'])->name('analyses');
                Route::get('analyses/export', [App\Http\Controllers\Finance\AccountAnalysisController::class, 'exportReport'])->name('analyses.export');
                Route::get('revenue', [App\Http\Controllers\Finance\RevenueReportController::class, 'index'])->name('revenue');
                Route::get('branches', [App\Http\Controllers\Finance\ReportController::class, 'branches'])->name('branches');
                Route::get('branches/export', [App\Http\Controllers\Finance\ReportController::class, 'exportBranches'])->name('branches.export');
                Route::get('trial-balance', [App\Http\Controllers\Finance\ReportController::class, 'trialBalance'])->name('trial-balance');
                Route::get('general-ledger', [App\Http\Controllers\Finance\ReportController::class, 'generalLedger'])->name('general-ledger');
                Route::get('balance-sheet', [App\Http\Controllers\Finance\ReportController::class, 'balanceSheet'])->name('balance-sheet');
                Route::get('income-statement', [App\Http\Controllers\Finance\ReportController::class, 'incomeStatement'])->name('income-statement');
                Route::get('cash-flow', [App\Http\Controllers\Finance\ReportController::class, 'cashFlow'])->name('cash-flow');
                Route::get('client-statement', [App\Http\Controllers\Finance\ReportController::class, 'clientStatement'])->name('client-statement');
                Route::get('accounts-receivable', [App\Http\Controllers\Finance\ReportController::class, 'accountsReceivable'])->name('accounts-receivable');
                Route::get('accounts-payable', [App\Http\Controllers\Finance\ReportController::class, 'accountsPayable'])->name('accounts-payable');
                Route::get('expense-report', [App\Http\Controllers\Finance\ReportController::class, 'expenseReport'])->name('expense-report');
                Route::get('project-profitability', [App\Http\Controllers\Finance\ReportController::class, 'projectProfitability'])->name('project-profitability');
                Route::get('custom', [App\Http\Controllers\Finance\ReportController::class, 'customReport'])->name('custom');
                // تصدير التقارير: نفس صلاحية العرض — من يستطيع رؤية التقرير يستطيع طلب الملف (طابور خلفي)
                Route::get('export/{reportType}', [App\Http\Controllers\Finance\ReportController::class, 'export'])->name('export');
                // تحميل مباشر PDF/XLSX (نفس الجلسة) — بدون طابور
                Route::get('export-download/{reportType}', [App\Http\Controllers\Finance\ReportController::class, 'exportDownload'])->name('export.download');
                // POST + JSON: لا يعلّق المتصفح في تنقل كامل؛ الواجهة تعيد تحميل Inertia لعرض flash
                Route::post('export-queue/{reportType}', [App\Http\Controllers\Finance\ReportController::class, 'exportQueue'])->name('export.queue');
            });
        });

        // طابور المالية لرحلة العميل (أوامر التوريد بدون أرقام مالية)
        Route::middleware('can:finance.price_quotes.view')->group(function () {
            Route::get('workflow-queue', [App\Http\Controllers\Finance\WorkflowQueueController::class, 'index'])->name('workflow-queue');
            Route::post('visit-fees/{assignment}/confirm', [App\Http\Controllers\Finance\WorkflowQueueController::class, 'confirmVisitFee'])->name('visit-fees.confirm')->whereNumber('assignment');
            Route::post('stage-amounts/{assignment}/{field}/confirm', [App\Http\Controllers\Finance\WorkflowQueueController::class, 'confirmStageAmount'])->name('stage-amounts.confirm')->whereNumber('assignment');
            Route::patch('supply-orders/{order}/order', [App\Http\Controllers\Finance\WorkflowQueueController::class, 'order'])->name('supply-orders.order')->whereNumber('order');
            Route::patch('supply-orders/{order}/receive', [App\Http\Controllers\Finance\WorkflowQueueController::class, 'receive'])->name('supply-orders.receive')->whereNumber('order');
        });
        // عروض الأسعار: صلاحية العرض تكفي دون finance.dashboard.view (دور المحاسب).
        Route::get('price-quotes/{price_quote}/export', [App\Http\Controllers\Finance\PriceQuoteController::class, 'export'])
            ->name('price-quotes.export')
            ->middleware('can:finance.price_quotes.view');
        Route::post('price-quotes/{price_quote}/accept', [App\Http\Controllers\Finance\PriceQuoteController::class, 'accept'])
            ->name('price-quotes.accept')
            ->middleware('can:finance.price_quotes.edit');
        Route::post('price-quotes/{price_quote}/convert-to-contract', [App\Http\Controllers\Finance\PriceQuoteController::class, 'convertToContract'])
            ->name('price-quotes.convert-to-contract')
            ->middleware('can:work.contracts.create');
        Route::put('price-quote-sections', [App\Http\Controllers\Finance\PriceQuoteController::class, 'sections'])->name('price-quote-sections')->middleware('can:finance.price_quotes.view');
        Route::resource('price-quotes', App\Http\Controllers\Finance\PriceQuoteController::class)->middleware('can:finance.price_quotes.view');
    });

    // Bind calendar event route parameter (must be before calendar routes that use it)
    Route::bind('calendarEvent', function ($value) {
        return \App\Models\CalendarEvent::findOrFail($value);
    });

    // Calendar Module Routes — صلاحيات دقيقة: عرض فقط لا يعطي تعديل/حذف/إنشاء
    Route::prefix('calendar')->name('calendar.')->middleware('can:calendar.view')->group(function () {
        Route::get('/', [App\Http\Controllers\CalendarController::class, 'index'])->name('index');
        Route::post('/track', [App\Http\Controllers\CalendarController::class, 'track'])
            ->name('track')
            ->middleware('throttle:120,1');
        Route::get('/events', [App\Http\Controllers\CalendarController::class, 'getEvents'])->name('events');
        Route::post('/', [App\Http\Controllers\CalendarController::class, 'store'])->name('store')->middleware('can:calendar.create');
        Route::match(['put', 'patch'], '/{calendarEvent}', [App\Http\Controllers\CalendarController::class, 'update'])->name('update')->middleware('can:calendar.edit');
        Route::match(['delete'], '/{calendarEvent}', [App\Http\Controllers\CalendarController::class, 'destroy'])->name('destroy')->middleware('can:calendar.delete');
    });

    // Comprehensive Reports — require reports.view
    Route::prefix('reports')->name('reports.')->middleware('can:reports.view')->group(function () {
        Route::get('/', [App\Http\Controllers\ComprehensiveReportController::class, 'index'])->name('index');

        // HR Reports
        Route::prefix('hr')->name('hr.')->group(function () {
            Route::get('employee-summary/export', [App\Http\Controllers\ComprehensiveReportController::class, 'employeeSummaryExport'])->name('employee-summary.export');
            Route::get('employee-summary', [App\Http\Controllers\ComprehensiveReportController::class, 'employeeSummary'])->name('employee-summary');
            Route::get('salary', [App\Http\Controllers\ComprehensiveReportController::class, 'salaryReport'])->name('salary')->middleware('can:hr.salaries.view_all');
            Route::get('attendance', [App\Http\Controllers\ComprehensiveReportController::class, 'attendanceReport'])->name('attendance');
            Route::get('leaves', [App\Http\Controllers\ComprehensiveReportController::class, 'leaveReport'])->name('leaves');
        });

        // Project Reports
        Route::prefix('projects')->name('projects.')->group(function () {
            Route::get('performance', [App\Http\Controllers\ComprehensiveReportController::class, 'projectPerformance'])->name('performance');
            Route::get('tasks', [App\Http\Controllers\ComprehensiveReportController::class, 'taskReport'])->name('tasks');
        });

        // Inventory Reports
        Route::prefix('inventory')->name('inventory.')->group(function () {
            Route::get('summary', [App\Http\Controllers\ComprehensiveReportController::class, 'inventorySummary'])->name('summary');
            Route::get('asset-utilization', [App\Http\Controllers\ComprehensiveReportController::class, 'assetUtilization'])->name('asset-utilization');
        });

        // Branch & Custody Reports
        Route::prefix('branches')->name('branches.')->group(function () {
            Route::get('performance', [App\Http\Controllers\ComprehensiveReportController::class, 'branchPerformance'])->name('performance');
        });
        Route::prefix('custodies')->name('custodies.')->group(function () {
            Route::get('report', [App\Http\Controllers\ComprehensiveReportController::class, 'custodyReport'])->name('report');
            Route::get('export', [App\Http\Controllers\ComprehensiveReportController::class, 'custodyReportExport'])->name('export');
        });

        // Financial Reports
        Route::prefix('finance')->name('finance.')->group(function () {
            Route::get('trial-balance', [App\Http\Controllers\ComprehensiveReportController::class, 'trialBalance'])->name('trial-balance');
            Route::get('balance-sheet', [App\Http\Controllers\ComprehensiveReportController::class, 'balanceSheet'])->name('balance-sheet');
            Route::get('income-statement', [App\Http\Controllers\ComprehensiveReportController::class, 'incomeStatement'])->name('income-statement');
            Route::get('cash-flow', [App\Http\Controllers\ComprehensiveReportController::class, 'cashFlow'])->name('cash-flow');
            Route::get('accounts-receivable', [App\Http\Controllers\ComprehensiveReportController::class, 'accountsReceivable'])->name('accounts-receivable');
            Route::get('accounts-payable', [App\Http\Controllers\ComprehensiveReportController::class, 'accountsPayable'])->name('accounts-payable');
            Route::get('expense-report', [App\Http\Controllers\ComprehensiveReportController::class, 'expenseReport'])->name('expense-report');
            Route::get('project-profitability', [App\Http\Controllers\ComprehensiveReportController::class, 'projectProfitability'])->name('project-profitability');
            Route::get('financial-summary', [App\Http\Controllers\ComprehensiveReportController::class, 'financialSummary'])->name('financial-summary');
        });
    });

    // Tickets Module Routes
    Route::bind('ticket', function (string $value) {
        return \App\Models\Ticket::findOrFail($value);
    });

    Route::prefix('tickets')->name('tickets.')->middleware('can:tickets.view')->group(function () {
        Route::get('/', [App\Http\Controllers\TicketController::class, 'index'])->name('index');
        Route::get('/create', [App\Http\Controllers\TicketController::class, 'create'])->name('create')->middleware('can:tickets.create');
        Route::get('/export', [App\Http\Controllers\TicketController::class, 'export'])->name('export')->middleware('can:tickets.export');
        Route::post('/', [App\Http\Controllers\TicketController::class, 'store'])->name('store')->middleware('can:tickets.create');
        Route::patch('/{ticket}/status', [App\Http\Controllers\TicketController::class, 'updateStatus'])->name('update-status')->middleware('can:tickets.edit');
        Route::patch('/{ticket}/assign', [App\Http\Controllers\TicketController::class, 'assign'])->name('assign')->middleware('can:tickets.edit');
        Route::post('/{ticket}/reply', [App\Http\Controllers\TicketController::class, 'reply'])->name('reply')->middleware('can:tickets.edit');
        Route::get('/{ticket}/edit', [App\Http\Controllers\TicketController::class, 'edit'])->name('edit')->middleware('can:tickets.edit');
        Route::get('/{ticket}', [App\Http\Controllers\TicketController::class, 'show'])->name('show');
        Route::put('/{ticket}', [App\Http\Controllers\TicketController::class, 'update'])->name('update')->middleware('can:tickets.edit');
        Route::delete('/{ticket}', [App\Http\Controllers\TicketController::class, 'destroy'])->name('destroy')->middleware('can:tickets.delete');
    });

    // QR Codes Module Routes
    Route::bind('qr', function (string $value) {
        return \App\Models\QrCode::findOrFail($value);
    });

    Route::prefix('qr')->name('qr.')->middleware('can:qr.view')->group(function () {
        Route::get('/', [App\Http\Controllers\QrCodeController::class, 'index'])->name('index');
        Route::get('/create', [App\Http\Controllers\QrCodeController::class, 'create'])->name('create')->middleware('can:qr.create');
        Route::post('/', [App\Http\Controllers\QrCodeController::class, 'store'])->name('store')->middleware('can:qr.create');
        Route::get('/statistics', [App\Http\Controllers\QrCodeController::class, 'statistics'])->name('statistics');
        Route::get('/export', [App\Http\Controllers\QrCodeController::class, 'exportPdf'])->name('export')->middleware('can:qr.export');
        Route::post('/cleanup', [App\Http\Controllers\QrCodeController::class, 'cleanup'])->name('cleanup')->middleware('can:qr.delete');
        Route::get('/{qr}', [App\Http\Controllers\QrCodeController::class, 'show'])->name('show');
        Route::get('/{qr}/edit', [App\Http\Controllers\QrCodeController::class, 'edit'])->name('edit')->middleware('can:qr.edit');
        Route::put('/{qr}', [App\Http\Controllers\QrCodeController::class, 'update'])->name('update')->middleware('can:qr.edit');
        Route::delete('/{qr}', [App\Http\Controllers\QrCodeController::class, 'destroy'])->name('destroy')->middleware('can:qr.delete');
        Route::post('/{qr}/toggle-status', [App\Http\Controllers\QrCodeController::class, 'toggleStatus'])->name('toggle-status')->middleware('can:qr.edit');
        Route::get('/{qr}/download', [App\Http\Controllers\QrCodeController::class, 'download'])->name('download');
        Route::post('/{qr}/meeting', [App\Http\Controllers\QrCodeController::class, 'storeMeeting'])->name('meeting.store');
    });
});

// Public QR scan route (no auth required) - must be outside auth middleware
Route::get('/qr/{qr}/scan', [App\Http\Controllers\QrCodeController::class, 'scan'])->name('qr.scan.public');

Route::middleware(['auth:web', 'ensure.user.active'])->group(function () {
    // لوحة المخزون + التقارير: مسارات ثابتة، وكل المسارات الأخرى تحت inventory/{prefix} لذا لا تعارض
    Route::get('/inventory', [App\Http\Controllers\Inventory\InventoryDashboardController::class, 'index'])->name('inventory.index')->middleware('can:warehouses.main.view');
    Route::get('/inventory/reports', [App\Http\Controllers\Inventory\InventoryReportController::class, 'index'])->name('inventory.reports.index')->middleware('can:warehouses.reports.view');
    Route::get('/inventory/reports/export', [App\Http\Controllers\Inventory\InventoryReportController::class, 'export'])->name('inventory.reports.export')->middleware('can:warehouses.reports.export');

    Route::bind('inventory', function (string $value) {
        return \App\Models\InventoryItem::findOrFail($value);
    });

    Route::bind('asset', function (string $value) {
        return \App\Models\Asset::findOrFail($value);
    });

    Route::bind('warehouse', function (string $value) {
        return \App\Models\Warehouse::findOrFail($value);
    });

    Route::bind('movement', function (string $value) {
        return \App\Models\StockMovement::findOrFail($value);
    });

    Route::bind('damage', function (string $value) {
        return \App\Models\DamageRecord::findOrFail($value);
    });

    // Warehouses Module (المخازن)
    // مسارات ثابتة (movements/transfers/damage) قبل /{warehouse} وإلا يُفسَّر الاسم كمعرّف مخزن فيُرجع 404.
    Route::prefix('inventory/warehouses')->name('warehouses.')->middleware('can:warehouses.main.view')->group(function () {
        Route::get('/', [App\Http\Controllers\Inventory\WarehouseController::class, 'index'])->name('index');
        Route::get('/create', [App\Http\Controllers\Inventory\WarehouseController::class, 'create'])->name('create')->middleware('can:warehouses.main.create');
        Route::post('/', [App\Http\Controllers\Inventory\WarehouseController::class, 'store'])->name('store')->middleware('can:warehouses.main.create');

        Route::get('/export', [App\Http\Controllers\Inventory\SheetController::class, 'warehousesExport'])->name('export')->middleware('can:warehouses.main.view');
        Route::get('/template', [App\Http\Controllers\Inventory\SheetController::class, 'warehousesTemplate'])->name('template')->middleware('can:warehouses.main.create');
        Route::post('/import', [App\Http\Controllers\Inventory\SheetController::class, 'warehousesImport'])->name('import')->middleware('can:warehouses.main.create');
        Route::get('/movements/export', [App\Http\Controllers\Inventory\SheetController::class, 'movementsExport'])->name('movements.export')->middleware('can:warehouses.movements.view');
        Route::get('/movements/template', [App\Http\Controllers\Inventory\SheetController::class, 'movementsTemplate'])->name('movements.template')->middleware('can:warehouses.movements.create');
        Route::post('/movements/import', [App\Http\Controllers\Inventory\SheetController::class, 'movementsImport'])->name('movements.import')->middleware('can:warehouses.movements.create');
        Route::get('/movements', [App\Http\Controllers\Inventory\StockMovementController::class, 'index'])->name('movements.index')->middleware('can:warehouses.movements.view');
        Route::get('/movements/create', [App\Http\Controllers\Inventory\StockMovementController::class, 'create'])->name('movements.create')->middleware('can:warehouses.movements.create');
        Route::post('/movements', [App\Http\Controllers\Inventory\StockMovementController::class, 'store'])->name('movements.store')->middleware('can:warehouses.movements.create');
        Route::post('/movements/{movement}/reverse', [App\Http\Controllers\Inventory\StockMovementController::class, 'reverse'])->name('movements.reverse')->middleware('can:warehouses.movements.create')->whereNumber('movement');

        Route::get('/transfers', [App\Http\Controllers\Inventory\StockTransferController::class, 'index'])->name('transfers.index')->middleware('can:warehouses.transfers.view');
        Route::get('/transfers/create', [App\Http\Controllers\Inventory\StockTransferController::class, 'create'])->name('transfers.create')->middleware('can:warehouses.transfers.create');
        Route::post('/transfers', [App\Http\Controllers\Inventory\StockTransferController::class, 'store'])->name('transfers.store')->middleware('can:warehouses.transfers.create');

        Route::get('/damage', [App\Http\Controllers\Inventory\DamageRecordController::class, 'index'])->name('damage.index')->middleware('can:warehouses.damage.view');
        Route::get('/damage/create', [App\Http\Controllers\Inventory\DamageRecordController::class, 'create'])->name('damage.create')->middleware('can:warehouses.damage.create');
        Route::post('/damage', [App\Http\Controllers\Inventory\DamageRecordController::class, 'store'])->name('damage.store')->middleware('can:warehouses.damage.create');
        Route::post('/damage/{damage}/approve', [App\Http\Controllers\Inventory\DamageRecordController::class, 'approve'])->name('damage.approve')->middleware('can:warehouses.damage.approve');

        Route::get('/{warehouse}', [App\Http\Controllers\Inventory\WarehouseController::class, 'show'])->name('show')->whereNumber('warehouse');
        Route::get('/{warehouse}/edit', [App\Http\Controllers\Inventory\WarehouseController::class, 'edit'])->name('edit')->middleware('can:warehouses.main.edit')->whereNumber('warehouse');
        Route::put('/{warehouse}', [App\Http\Controllers\Inventory\WarehouseController::class, 'update'])->name('update')->middleware('can:warehouses.main.edit')->whereNumber('warehouse');
        Route::delete('/{warehouse}', [App\Http\Controllers\Inventory\WarehouseController::class, 'destroy'])->name('destroy')->middleware('can:warehouses.main.delete')->whereNumber('warehouse');
    });

    // نفس صفحة النواقص/طلبات التوريد لكن تحت المخزون كي لا ينتقل المستخدم لموديول المكتب الفني
    Route::get('inventory/shortages', [\App\Http\Controllers\TechnicalOfficeController::class, 'shortages'])->name('inventory.shortages')->middleware('permission.any:workflow.materials.manage,workflow.materials.view');

    // المرتجع: خامة رجعت لمخزوننا أو العميل اشتراها من بره
    Route::get('inventory/returns/export', [App\Http\Controllers\Inventory\SheetController::class, 'returnsExport'])->name('inventory.returns.export')->middleware('permission.any:workflow.materials.manage,workflow.materials.view');
    Route::get('inventory/returns/template', [App\Http\Controllers\Inventory\SheetController::class, 'returnsTemplate'])->name('inventory.returns.template')->middleware('permission.any:workflow.materials.manage,workflow.materials.add');
    Route::post('inventory/returns/import', [App\Http\Controllers\Inventory\SheetController::class, 'returnsImport'])->name('inventory.returns.import')->middleware('permission.any:workflow.materials.manage,workflow.materials.add');

    Route::controller(\App\Http\Controllers\Inventory\MaterialReturnController::class)->prefix('inventory/returns')->name('inventory.returns')->group(function () {
        Route::get('/', 'index')->middleware('permission.any:workflow.materials.manage,workflow.materials.view');
        Route::post('/', 'store')->name('.store')->middleware('permission.any:workflow.materials.manage,workflow.materials.add');
        Route::put('{materialReturn}', 'update')->name('.update')->whereNumber('materialReturn')->middleware('permission.any:workflow.materials.manage,workflow.materials.add');
    });

    // الجرد السنوي
    Route::controller(\App\Http\Controllers\Inventory\StockCountController::class)->prefix('inventory/counts')->name('inventory.counts.')->middleware('can:warehouses.count.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store')->middleware('can:warehouses.count.create');
        Route::get('/{stockCount}', 'show')->name('show')->whereNumber('stockCount');
        Route::put('/{stockCount}', 'update')->name('update')->whereNumber('stockCount')->middleware('can:warehouses.count.create');
        Route::post('/{stockCount}/approve', 'approve')->name('approve')->whereNumber('stockCount')->middleware('can:warehouses.count.approve');
    });

    // سندات القبض والصرف ودفعات الموردين
    Route::prefix('finance')->name('finance.')->middleware(['finance.mutations', 'finance.branch'])->group(function () {
        Route::get('vouchers', [App\Http\Controllers\Finance\VoucherController::class, 'index'])->name('vouchers.index')->middleware('can:finance.vouchers.view');
        Route::get('vouchers/{voucher}/print', [App\Http\Controllers\Finance\VoucherController::class, 'print'])->name('vouchers.print')->middleware('can:finance.vouchers.view')->whereNumber('voucher');
        Route::put('vouchers/{voucher}', [App\Http\Controllers\Finance\VoucherController::class, 'update'])->name('vouchers.update')->middleware('can:finance.vouchers.edit')->whereNumber('voucher');
        Route::post('vouchers/{voucher}/attachments', [App\Http\Controllers\Finance\VoucherController::class, 'storeAttachment'])->name('vouchers.attachments.store')->middleware('can:finance.vouchers.edit')->whereNumber('voucher');
        Route::get('vouchers/{voucher}/attachments/{attachment}', [App\Http\Controllers\Finance\VoucherController::class, 'downloadAttachment'])->name('vouchers.attachments.download')->middleware('can:finance.vouchers.view')->whereNumber(['voucher', 'attachment']);
        Route::delete('vouchers/{voucher}/attachments/{attachment}', [App\Http\Controllers\Finance\VoucherController::class, 'destroyAttachment'])->name('vouchers.attachments.destroy')->middleware('can:finance.vouchers.edit')->whereNumber(['voucher', 'attachment']);
        Route::get('supplier-payments', [App\Http\Controllers\Inventory\SupplierPaymentController::class, 'index'])->name('supplier-payments.index')->middleware('can:finance.supplier_payments.view');
        Route::get('supplier-payments/create', [App\Http\Controllers\Inventory\SupplierPaymentController::class, 'create'])->name('supplier-payments.create')->middleware('can:finance.supplier_payments.create');
        Route::post('supplier-payments/{supplier}', [App\Http\Controllers\Inventory\SupplierPaymentController::class, 'store'])->name('supplier-payments.store')->middleware('can:finance.supplier_payments.create')->whereNumber('supplier');
        Route::delete('supplier-payments/{supplier}/{payment}', [App\Http\Controllers\Inventory\SupplierPaymentController::class, 'destroy'])->name('supplier-payments.destroy')->middleware('can:finance.supplier_payments.delete')->whereNumber(['supplier', 'payment']);
    });

    // المستخلصات وحسابات الموردين والالتزامات والخزينة والشيكات والمستندات البنكية (كلها أرقام مالية)
    Route::prefix('finance')->name('finance.')->middleware(['finance.mutations', 'finance.branch'])->group(function () {
        Route::controller(App\Http\Controllers\Finance\ProgressClaimController::class)->group(function () {
            foreach (['client', 'subcontractor'] as $direction) {
                Route::prefix("{$direction}-claims")->name("{$direction}-claims.")->group(function () use ($direction) {
                    Route::get('/', 'index')->name('index')->defaults('direction', $direction)->middleware('can:finance.progress_claims.view');
                    Route::get('export', 'export')->name('export')->defaults('direction', $direction)->middleware('can:finance.progress_claims.view');
                    Route::get('create', 'create')->name('create')->defaults('direction', $direction)->middleware('can:finance.progress_claims.create');
                    Route::post('/', 'store')->name('store')->defaults('direction', $direction)->middleware('can:finance.progress_claims.create');
                });
            }
            Route::prefix('progress-claims/{claim}')->name('progress-claims.')->whereNumber('claim')->group(function () {
                Route::get('/', 'show')->name('show')->middleware('can:finance.progress_claims.view');
                Route::get('print', 'print')->name('print')->middleware('can:finance.progress_claims.view');
                Route::get('edit', 'edit')->name('edit')->middleware('can:finance.progress_claims.edit');
                Route::put('/', 'update')->name('update')->middleware('can:finance.progress_claims.edit');
                Route::delete('/', 'destroy')->name('destroy')->middleware('can:finance.progress_claims.delete');
                Route::post('submit', 'submit')->name('submit')->middleware('can:finance.progress_claims.edit');
                Route::post('return', 'returnToDraft')->name('return')->middleware('can:finance.progress_claims.approve');
                Route::post('approve', 'approve')->name('approve')->middleware('can:finance.progress_claims.approve');
                Route::post('cancel', 'cancel')->name('cancel')->middleware('can:finance.progress_claims.approve');
                Route::post('release-retention', 'releaseRetention')->name('release-retention')->middleware('can:finance.progress_claims.approve');
            });
        });
        Route::controller(App\Http\Controllers\Finance\SupplierAccountController::class)->group(function () {
            Route::get('suppliers', 'index')->name('suppliers.index')->middleware('can:finance.suppliers.view');
            Route::get('suppliers/export', 'export')->name('suppliers.export')->middleware('can:finance.suppliers.view');
            Route::post('suppliers', 'store')->name('suppliers.store')->middleware('can:finance.suppliers.create');
            Route::get('suppliers/{supplier}', 'show')->name('suppliers.show')->middleware('can:finance.suppliers.view')->whereNumber('supplier');
            Route::put('suppliers/{supplier}', 'update')->name('suppliers.update')->middleware('can:finance.suppliers.edit')->whereNumber('supplier');
            Route::get('suppliers/{supplier}/export', 'exportStatement')->name('suppliers.statement.export')->middleware('can:finance.suppliers.view')->whereNumber('supplier');
            Route::get('supplier-invoices', 'invoices')->name('supplier-invoices.index')->middleware('can:finance.suppliers.view');
            Route::post('supplier-invoices', 'storeInvoice')->name('supplier-invoices.store')->middleware('can:finance.supplier_invoices.create');
            Route::put('supplier-invoices/{invoice}', 'updateInvoice')->name('supplier-invoices.update')->middleware('can:finance.supplier_invoices.create')->whereNumber('invoice');
            Route::delete('supplier-invoices/{invoice}', 'destroyInvoice')->name('supplier-invoices.destroy')->middleware('can:finance.supplier_invoices.delete')->whereNumber('invoice');
        });
        Route::controller(App\Http\Controllers\Finance\LiabilityController::class)->prefix('liabilities')->name('liabilities.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('can:finance.liabilities.view');
            Route::get('export', 'export')->name('export')->middleware('can:finance.liabilities.view');
            Route::post('/', 'store')->name('store')->middleware('can:finance.liabilities.create');
            Route::put('{liability}', 'update')->name('update')->middleware('can:finance.liabilities.edit')->whereNumber('liability');
            Route::delete('{liability}', 'destroy')->name('destroy')->middleware('can:finance.liabilities.delete')->whereNumber('liability');
            Route::post('{liability}/pay', 'pay')->name('pay')->middleware('can:finance.liabilities.pay')->whereNumber('liability');
            Route::delete('payments/{payment}', 'destroyPayment')->name('payments.destroy')->middleware('can:finance.liabilities.delete')->whereNumber('payment');
        });
        Route::controller(App\Http\Controllers\Finance\TreasuryController::class)->prefix('treasury')->name('treasury.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('can:finance.treasury.view');
            Route::get('export', 'export')->name('export')->middleware('can:finance.treasury.view');
            Route::post('transfers', 'transfer')->name('transfers.store')->middleware('can:finance.treasury.create');
            Route::delete('transfers/{transfer}', 'destroyTransfer')->name('transfers.destroy')->middleware('can:finance.treasury.delete')->whereNumber('transfer');
        });
        Route::controller(App\Http\Controllers\Finance\ChequeController::class)->prefix('cheques')->name('cheques.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('can:finance.cheques.view');
            Route::get('export', 'export')->name('export')->middleware('can:finance.cheques.view');
            Route::post('/', 'store')->name('store')->middleware('can:finance.cheques.create');
            Route::put('{cheque}', 'update')->name('update')->middleware('can:finance.cheques.edit')->whereNumber('cheque');
            Route::post('{cheque}/move', 'move')->name('move')->middleware('can:finance.cheques.edit')->whereNumber('cheque');
            Route::delete('{cheque}', 'destroy')->name('destroy')->middleware('can:finance.cheques.delete')->whereNumber('cheque');
        });
        Route::controller(App\Http\Controllers\Finance\BankInstrumentController::class)->group(function () {
            foreach (App\Http\Controllers\Finance\BankInstrumentController::ROUTES as $kind => $path) {
                Route::get($path, 'index')->name("{$path}.index")->defaults('kind', $kind)->middleware('can:finance.bank_instruments.view');
                Route::get("{$path}/export", 'export')->name("{$path}.export")->defaults('kind', $kind)->middleware('can:finance.bank_instruments.view');
                Route::post($path, 'store')->name("{$path}.store")->defaults('kind', $kind)->middleware('can:finance.bank_instruments.create');
            }
            Route::get('bank-instruments/{instrument}', 'show')->name('bank-instruments.show')->middleware('can:finance.bank_instruments.view')->whereNumber('instrument');
            Route::put('bank-instruments/{instrument}', 'update')->name('bank-instruments.update')->middleware('can:finance.bank_instruments.edit')->whereNumber('instrument');
            Route::delete('bank-instruments/{instrument}', 'destroy')->name('bank-instruments.destroy')->middleware('can:finance.bank_instruments.delete')->whereNumber('instrument');
            Route::post('bank-instruments/{instrument}/movements', 'storeMovement')->name('bank-instruments.movements.store')->middleware('can:finance.bank_instruments.edit')->whereNumber('instrument');
            Route::post('bank-instrument-movements/{bankMovement}/post', 'postMovement')->name('bank-instruments.movements.post')->middleware('can:finance.bank_instruments.edit')->whereNumber('bankMovement');
            Route::delete('bank-instrument-movements/{bankMovement}', 'destroyMovement')->name('bank-instruments.movements.destroy')->middleware('can:finance.bank_instruments.delete')->whereNumber('bankMovement');
        });
    });

    // التوريد والموردون: بادئة ثابتة inventory/supply لا تتعارض مع /inventory/items/{inventory}
    Route::prefix('inventory/supply')->name('inventory.supply.')->group(function () {
        Route::get('/', [App\Http\Controllers\Inventory\SupplyOrderController::class, 'index'])->name('index')->middleware('permission.any:warehouses.supply_orders.view,warehouses.suppliers.view');
        Route::get('/suppliers/export', [App\Http\Controllers\Inventory\SheetController::class, 'suppliersExport'])->name('suppliers.export')->middleware('can:warehouses.suppliers.view');
        Route::get('/suppliers/template', [App\Http\Controllers\Inventory\SheetController::class, 'suppliersTemplate'])->name('suppliers.template')->middleware('can:warehouses.suppliers.create');
        Route::post('/suppliers/import', [App\Http\Controllers\Inventory\SheetController::class, 'suppliersImport'])->name('suppliers.import')->middleware('can:warehouses.suppliers.create');
        Route::post('/suppliers', [App\Http\Controllers\Inventory\SupplierController::class, 'store'])->name('suppliers.store')->middleware('can:warehouses.suppliers.create');
        Route::put('/suppliers/{supplier}', [App\Http\Controllers\Inventory\SupplierController::class, 'update'])->name('suppliers.update')->middleware('can:warehouses.suppliers.edit')->whereNumber('supplier');
        Route::delete('/suppliers/{supplier}', [App\Http\Controllers\Inventory\SupplierController::class, 'destroy'])->name('suppliers.destroy')->middleware('can:warehouses.suppliers.delete')->whereNumber('supplier');
        Route::post('/suppliers/{supplier}/payments', [App\Http\Controllers\Inventory\SupplierPaymentController::class, 'store'])->name('suppliers.payments.store')->middleware('can:warehouses.suppliers.edit')->whereNumber('supplier');
        Route::delete('/suppliers/{supplier}/payments/{payment}', [App\Http\Controllers\Inventory\SupplierPaymentController::class, 'destroy'])->name('suppliers.payments.destroy')->middleware('can:warehouses.suppliers.edit')->whereNumber(['supplier', 'payment']);
        Route::put('/orders/{supplyOrder}', [App\Http\Controllers\Inventory\SupplyOrderController::class, 'update'])->name('orders.update')->middleware('can:warehouses.supply_orders.edit')->whereNumber('supplyOrder');
        Route::post('/orders/{supplyOrder}/cancel', [App\Http\Controllers\Inventory\SupplyOrderController::class, 'cancel'])->name('orders.cancel')->middleware('can:warehouses.supply_orders.edit')->whereNumber('supplyOrder');
        Route::delete('/orders/{supplyOrder}', [App\Http\Controllers\Inventory\SupplyOrderController::class, 'destroy'])->name('orders.destroy')->middleware('can:warehouses.supply_orders.delete')->whereNumber('supplyOrder');
    });

    // Inventory items (stock) — backward compat
    Route::prefix('inventory/items')->name('inventory.items.')->middleware('can:warehouses.main.view')->group(function () {
        Route::get('/', [App\Http\Controllers\Inventory\InventoryController::class, 'index'])->name('index')->middleware('can:warehouses.items.view');
        Route::get('/create', [App\Http\Controllers\Inventory\InventoryController::class, 'create'])->name('create')->middleware('can:warehouses.items.create');
        Route::post('/', [App\Http\Controllers\Inventory\InventoryController::class, 'store'])->name('store')->middleware('can:warehouses.items.create');
        Route::get('/export', [App\Http\Controllers\Inventory\SheetController::class, 'itemsExport'])->name('export')->middleware('can:warehouses.items.view');
        Route::get('/template', [App\Http\Controllers\Inventory\SheetController::class, 'itemsTemplate'])->name('template')->middleware('can:warehouses.items.create');
        Route::post('/import', [App\Http\Controllers\Inventory\SheetController::class, 'itemsImport'])->name('import')->middleware('can:warehouses.items.create');
        Route::get('/{inventory}', [App\Http\Controllers\Inventory\InventoryController::class, 'show'])->name('show')->middleware('can:warehouses.items.view');
        Route::get('/{inventory}/edit', [App\Http\Controllers\Inventory\InventoryController::class, 'edit'])->name('edit')->middleware('can:warehouses.items.edit');
        Route::put('/{inventory}', [App\Http\Controllers\Inventory\InventoryController::class, 'update'])->name('update')->middleware('can:warehouses.items.edit');
        Route::delete('/{inventory}', [App\Http\Controllers\Inventory\InventoryController::class, 'destroy'])->name('destroy')->middleware('can:warehouses.items.delete');
        Route::post('/{inventory}/distribute', [App\Http\Controllers\Inventory\InventoryController::class, 'distribute'])->name('distribute')->middleware('can:warehouses.transfers.create');
        Route::post('/{inventory}/adjust-stock', [App\Http\Controllers\Inventory\InventoryController::class, 'adjustStock'])->name('adjust-stock')->middleware('can:warehouses.movements.create');
    });

    // Assets Module (الأصول)
    Route::prefix('assets')->name('assets.')->middleware('can:assets.main.view')->group(function () {
        Route::get('/', [App\Http\Controllers\Inventory\AssetController::class, 'index'])->name('index');
        Route::get('/create', [App\Http\Controllers\Inventory\AssetController::class, 'create'])->name('create')->middleware('can:assets.main.create');
        Route::post('/', [App\Http\Controllers\Inventory\AssetController::class, 'store'])->name('store')->middleware('can:assets.main.create');
        Route::post('/generate-tag', [App\Http\Controllers\Inventory\AssetController::class, 'generateTag'])->name('generate-tag');
        Route::post('/generate-serial', [App\Http\Controllers\Inventory\AssetController::class, 'generateSerial'])->name('generate-serial');
        Route::get('/export', [App\Http\Controllers\Inventory\SheetController::class, 'assetsExport'])->name('export')->middleware('can:assets.main.view');
        Route::get('/template', [App\Http\Controllers\Inventory\SheetController::class, 'assetsTemplate'])->name('template')->middleware('can:assets.main.create');
        Route::post('/import', [App\Http\Controllers\Inventory\SheetController::class, 'assetsImport'])->name('import')->middleware('can:assets.main.create');
        Route::get('/{asset}', [App\Http\Controllers\Inventory\AssetController::class, 'show'])->name('show');
        Route::get('/{asset}/edit', [App\Http\Controllers\Inventory\AssetController::class, 'edit'])->name('edit')->middleware('can:assets.main.edit');
        Route::put('/{asset}', [App\Http\Controllers\Inventory\AssetController::class, 'update'])->name('update')->middleware('can:assets.main.edit');
        Route::post('/{asset}/assign', [App\Http\Controllers\Inventory\AssetController::class, 'assign'])->name('assign')->middleware('can:assets.main.assign');
        Route::post('/{asset}/unassign', [App\Http\Controllers\Inventory\AssetController::class, 'unassign'])->name('unassign')->middleware('can:assets.main.assign');
        Route::post('/{asset}/transfer', [App\Http\Controllers\Inventory\AssetController::class, 'transfer'])->name('transfer')->middleware('can:assets.main.assign');
        Route::middleware('can:assets.main.depreciate')->controller(\App\Http\Controllers\Inventory\AssetDepreciationController::class)->group(function () {
            Route::post('/depreciate', 'run')->name('depreciate');
            Route::put('/{asset}/depreciation', 'update')->name('depreciation.update');
            Route::post('/{asset}/additions', 'addition')->name('additions.store');
        });
        Route::delete('/{asset}', [App\Http\Controllers\Inventory\AssetController::class, 'destroy'])->name('destroy')->middleware('can:assets.main.delete');
    });

    Route::get('/inventory/assets/create', fn (\Illuminate\Http\Request $request) => redirect()->route('assets.create', $request->query()))->name('inventory.assets.create');
    Route::get('/inventory/assets/{asset}', fn ($asset) => redirect()->route('assets.show', $asset))->name('inventory.assets.show');
    Route::get('/inventory/assets/{asset}/edit', fn ($asset) => redirect()->route('assets.edit', $asset))->name('inventory.assets.edit');

    // KPIs Module Routes
    Route::bind('kpi', function (string $value) {
        return \App\Models\KPI::findOrFail($value);
    });

    Route::bind('kpiTask', function (string $value) {
        return \App\Models\KPITask::findOrFail($value);
    });

    Route::prefix('kpis')->name('kpis.')->middleware('can:kpis.view')->group(function () {
        Route::get('/', [KPIController::class, 'index'])->name('index');
        Route::get('/create', [KPIController::class, 'create'])->name('create')->middleware('can:kpis.create');
        Route::post('/', [KPIController::class, 'store'])->name('store')->middleware('can:kpis.create');
        Route::get('/{kpi}', [KPIController::class, 'show'])->name('show');
        Route::get('/{kpi}/edit', [KPIController::class, 'edit'])->name('edit')->middleware('can:kpis.edit');
        Route::put('/{kpi}', [KPIController::class, 'update'])->name('update')->middleware('can:kpis.edit');
        Route::delete('/{kpi}', [KPIController::class, 'destroy'])->name('destroy')->middleware('can:kpis.delete');
        Route::post('/{kpi}/calculate', [KPIController::class, 'calculate'])->name('calculate')->middleware('can:kpis.manage');
        Route::post('/{kpi}/measurements', [KPIController::class, 'storeMeasurement'])->name('measurements.store')->middleware('can:kpis.manage');
        Route::delete('/{kpi}/measurements/{measurement}', [KPIController::class, 'destroyMeasurement'])->name('measurements.destroy')->middleware('can:kpis.manage');
        Route::get('/{kpi}/report', [KPIController::class, 'report'])->name('report');
        Route::post('/{kpi}/tasks', [KPIController::class, 'addTask'])->name('tasks.store')->middleware('can:kpis.manage');
        Route::put('/{kpi}/tasks/{kpiTask}', [KPIController::class, 'updateTask'])->name('tasks.update')->middleware('can:kpis.manage');
        Route::delete('/{kpi}/tasks/{kpiTask}', [KPIController::class, 'removeTask'])->name('tasks.destroy')->middleware('can:kpis.manage');
    });

    // Branches Module Routes
    Route::get('branches/export', [BranchController::class, 'export'])->name('branches.export')->middleware('can:branches.export');
    Route::resource('branches', BranchController::class)->middleware('can:branches.view');

    // Custodies Module Routes
    // عرض العهدة وتسجيل المصروفات لصاحب العهدة دون صلاحية finance.custodies.view — التحقق في CustodyController.
    Route::prefix('custodies')->name('custodies.')->group(function () {
        Route::get('/mine', [CustodyController::class, 'mine'])->name('mine');

        Route::middleware('can:finance.custodies.view')->group(function () {
            Route::get('/', [CustodyController::class, 'index'])->name('index');
            Route::get('/create', [CustodyController::class, 'create'])->name('create')->middleware('can:finance.custodies.create');
            Route::post('/', [CustodyController::class, 'store'])->name('store')->middleware('can:finance.custodies.create');
            Route::get('/reports/employee-file', [CustodyController::class, 'employeeCustodyFile'])->name('reports.employee-file');
            Route::get('/reports/employee-file/{user}', [CustodyController::class, 'employeeCustodyFileShow'])->name('reports.employee-file.show');
            Route::get('/{custody}/edit', [CustodyController::class, 'edit'])->name('edit')->middleware('can:finance.custodies.edit');
            Route::put('/{custody}', [CustodyController::class, 'update'])->name('update')->middleware('can:finance.custodies.edit');
            Route::delete('/{custody}', [CustodyController::class, 'destroy'])->name('destroy')->middleware('can:finance.custodies.delete');
            Route::post('/{custody}/approve-accountant', [CustodyController::class, 'approveByAccountant'])->name('approve-accountant');
            Route::post('/{custody}/reject-accountant', [CustodyController::class, 'rejectByAccountant'])->name('reject-accountant');
            Route::post('/{custody}/approve-admin', [CustodyController::class, 'approveByAdmin'])->name('approve-admin');
            Route::post('/{custody}/reject-admin', [CustodyController::class, 'rejectByAdmin'])->name('reject-admin');
            Route::post('/{custody}/close', [CustodyController::class, 'close'])->name('close');
            Route::post('/{custody}/settle', [CustodyController::class, 'settle'])->name('settle');
            Route::post('/{custody}/renew', [CustodyController::class, 'renew'])->name('renew')->middleware('can:finance.custodies.edit');
        });

        Route::post('/{custody}/add-expense', [CustodyController::class, 'addExpense'])->name('add-expense');
        Route::put('/{custody}/expenses/{expense}', [CustodyController::class, 'updateExpense'])->name('expenses.update');
        Route::post('/{custody}/expenses/{expense}/approve', [CustodyController::class, 'approveExpense'])->name('expenses.approve');
        Route::post('/{custody}/expenses/{expense}/void', [CustodyController::class, 'voidExpense'])->name('expenses.void');
        Route::post('/{custody}/expenses/{expense}/reject', [CustodyController::class, 'rejectExpense'])->name('expenses.reject');
        Route::delete('/{custody}/expenses/{expense}', [CustodyController::class, 'destroyExpense'])->name('expenses.destroy');
        Route::get('/{custody}', [CustodyController::class, 'show'])->name('show');
    });

});

// 404 fallback: إرجاع HTML صريح دائماً — لا اعتماد على معالج الاستثناءات لتفادي استجابة فارغة
Route::fallback(function () {
    if (request()->header('X-Inertia')) {
        return Inertia::render('errors/UnifiedErrorPage', [
            'type' => 'resource_not_found',
            'message' => 'الصفحة أو المورد غير موجود.',
        ])->toResponse(request())->setStatusCode(404);
    }

    return response(
        '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>404 - غير موجود</title></head><body><h1>404</h1><p>الصفحة غير موجودة. <a href="/">الرئيسية</a></p></body></html>',
        404
    )->header('Content-Type', 'text/html; charset=utf-8');
});
