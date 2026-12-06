<?php

use App\Http\Controllers\Api\AuthSessionController;
use App\Http\Controllers\Api\BranchApiController;
use App\Http\Controllers\Api\ClientApiController;
use App\Http\Controllers\Api\ContractApiController;
use App\Http\Controllers\Api\CrmDashboardController;
use App\Http\Controllers\Api\EmployeeApiController;
use App\Http\Controllers\Api\ProjectApiController;
use App\Http\Controllers\Api\TaskApiController;
use App\Http\Controllers\Auth\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (versioned under v1 for stable contract; legacy /api/* preserved)
|--------------------------------------------------------------------------
*/

// Minimal probe for load balancers — no auth (keep latency flat).
Route::get('/health', [\App\Http\Controllers\Api\HealthController::class, 'index']);

// Drift / integrity: requires DEPLOY_INFO_TOKEN + X-Deploy-Info-Token (see config/deploy.php).
Route::get('/deployment/manifest', [\App\Http\Controllers\Api\DeploymentInfoController::class, 'manifest'])
    ->middleware('throttle:30,1');

// Internal sync API (local → production). Protected by token + optional IP whitelist. No direct DB exposure.
Route::post('/internal/sync', \App\Http\Controllers\Api\InternalSyncController::class)
    ->middleware([\App\Http\Middleware\EnsureInternalSyncToken::class, 'throttle:internal-sync'])
    ->name('api.internal.sync');

// Deeper health: policy evaluated per-request (see ResolveSensitiveApiHealthAccess).
Route::middleware(['throttle:120,1', 'api.health.policy'])->group(function () {
    Route::get('/health/detailed', [\App\Http\Controllers\Api\HealthController::class, 'detailed']);
    Route::get('/health/metrics', [\App\Http\Controllers\Api\HealthController::class, 'metrics']);
    Route::get('/health/system-status', [\App\Http\Controllers\Api\HealthController::class, 'systemStatus']);
    Route::get('/health/api-health', [\App\Http\Controllers\Api\HealthController::class, 'apiHealth']);
});

$apiLoginThrottle = config('security.force_api_login_rate_limit', true) ? 'throttle:10,1' : 'throttle:2000,1';

$registrationMiddleware = [\App\Http\Middleware\EnsurePublicApiRegistrationAllowed::class];

$authRoutes = function () use ($apiLoginThrottle, $registrationMiddleware) {
    Route::post('/login', [AuthController::class, 'login'])->middleware($apiLoginThrottle);
    Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('throttle:30,1');
    Route::post('/register', [AuthController::class, 'register'])->middleware(array_merge($registrationMiddleware, ['throttle:5,1']));
    Route::post('/two-factor-challenge', [AuthController::class, 'twoFactorChallenge'])->middleware('throttle:30,1');
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    Route::get('/user', [AuthController::class, 'user'])->middleware('auth:sanctum');
};

// Same limiter as v1 CRUD (per-user api:user:{id}) — avoids a stricter 120/min on dashboard alone vs employees (480/min), which breaks shared-token load tests and skews fairness.
$crmRoutes = function () {
    Route::get('/dashboard', [CrmDashboardController::class, 'index'])->middleware('throttle:api');
    Route::get('/statistics', [CrmDashboardController::class, 'statistics'])->middleware('throttle:api');
    Route::get('/recent-transactions', [CrmDashboardController::class, 'recentTransactions'])->middleware('throttle:api');
    Route::get('/activity-timeline', [CrmDashboardController::class, 'activityTimeline'])->middleware('throttle:api');
};

// Legacy (unchanged) — /api/auth/*, /api/crm/*
Route::prefix('auth')->group($authRoutes);
Route::prefix('crm')->middleware(['auth:sanctum', 'can:finance.dashboard.view'])->group($crmRoutes);

// Versioned API — /api/v1/auth/*, /api/v1/crm/*
Route::prefix('v1')->group(function () use ($authRoutes, $crmRoutes) {
    Route::prefix('auth')->group($authRoutes);
    Route::middleware(['auth:sanctum', 'throttle:api'])->prefix('auth')->group(function () {
        Route::get('/sessions', [AuthSessionController::class, 'index']);
        Route::delete('/sessions/{userSession}', [AuthSessionController::class, 'destroy']);
    });
    Route::prefix('crm')->middleware(['auth:sanctum', 'can:finance.dashboard.view'])->group($crmRoutes);
});

// Full CRUD API: method-aware permissions (view/create/edit/delete) before controller; O(1) via cached slugs + Gate.
Route::middleware(['auth:sanctum', 'throttle:api'])->prefix('v1')->group(function () {
    Route::get('projects/{project}/attachments/{attachment}/download-url', [ProjectApiController::class, 'attachmentDownloadUrl'])
        ->name('api.projects.attachments.download-url');
    Route::apiResource('projects', ProjectApiController::class)->names('api.projects')->middleware('api.crud:work.projects');
    Route::apiResource('clients', ClientApiController::class)->names('api.clients')->middleware('api.crud:clients');
    Route::apiResource('tasks', TaskApiController::class)->names('api.tasks')->middleware('api.crud:work.tasks');
    Route::apiResource('contracts', ContractApiController::class)->names('api.contracts')->middleware('api.crud:work.contracts');
    Route::apiResource('branches', BranchApiController::class)->names('api.branches')->middleware('api.crud:branches');
    // {employee} يُحلّ عبر AppServiceProvider: نفس نطاق قائمة HR (أدوار الكادر الداخلي + محذوف ناعماً عند الحاجة)
    Route::apiResource('employees', EmployeeApiController::class)->names('api.employees')->middleware('api.crud:hr.employees');
});
