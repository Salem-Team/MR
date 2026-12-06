# =============================================================================
# VERIFY + MEET TARGET (PowerShell) — run locally; repeat until target met on server
# Usage: .\deployment\verify-and-meet-target.ps1
# =============================================================================

$ErrorActionPreference = "Stop"
Set-Location $PSScriptRoot\..

Write-Host "=== Verify and meet target (local) ===" -ForegroundColor Cyan

# 1) Laravel caches (route first after clear so config:cache can load app)
Write-Host "[1/4] Building Laravel caches..." -ForegroundColor Yellow
php artisan optimize:clear --quiet
php artisan route:cache --quiet
if ((Test-Path '.rootk/tenant.env') -or (Test-Path '.rootk/branding.json')) { php artisan config:clear --quiet } else { php artisan config:cache --quiet }
php artisan view:cache --quiet
php artisan event:cache 2>$null
Write-Host "  Done." -ForegroundColor Green

# 2) Smoke tests (same files that were in phpunit "Critical" suite; suite removed to avoid running every test twice)
Write-Host "[2/4] Running smoke tests..." -ForegroundColor Yellow
$smoke = @(
    'tests/Unit/ControllerResponseTraitTest.php',
    'tests/Unit/ExampleTest.php',
    'tests/Unit/SystemNotificationTest.php',
    'tests/Feature/Api/HealthControllerTest.php',
    'tests/Feature/Api/ApiErrorEnvelopeTest.php',
    'tests/Feature/PingEndpointTest.php'
)
$testResult = php -d max_execution_time=0 artisan test @smoke 2>&1
if ($LASTEXITCODE -ne 0) {
    Write-Host $testResult
    Write-Host "  FAIL: Smoke tests failed." -ForegroundColor Red
    exit 1
}
Write-Host "  Smoke tests passed." -ForegroundColor Green

# 3) Stress
Write-Host "[3/4] Local stress (50 requests)..." -ForegroundColor Yellow
$stressOut = php deployment\stress-test-local.php 50 2>&1
Write-Host $stressOut
if ($stressOut -match "5xx/other=0") {
    Write-Host "  No 5xx in stress test." -ForegroundColor Green
} else {
    Write-Host "  WARN: Check stress output for 5xx." -ForegroundColor Yellow
}

# 4) Server reminder
Write-Host "[4/4] Load test (server only)..." -ForegroundColor Yellow
Write-Host "  On server run: wrk -t12 -c400 -d30s http://YOUR_SERVER/ping" -ForegroundColor Gray
Write-Host "  Target: >=1000 req/s, 0% errors. See deployment/VERIFY-UNTIL-TARGET.md" -ForegroundColor Gray

Write-Host "=== Done ===" -ForegroundColor Cyan
