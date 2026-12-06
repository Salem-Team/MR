# Clear cache then run ClientsSuperadminCanAddEditDeleteTest
# Run: powershell -ExecutionPolicy Bypass -File scripts/clear-cache-and-test-clients.ps1

Set-Location $PSScriptRoot\..

Write-Host "=== 1) view:clear ===" -ForegroundColor Cyan
php artisan view:clear
if ($LASTEXITCODE -ne 0) { Write-Host "Warning: view:clear failed" -ForegroundColor Yellow }

Write-Host "`n=== 2) auth:clear-user-cache ===" -ForegroundColor Cyan
php artisan auth:clear-user-cache
if ($LASTEXITCODE -ne 0) { Write-Host "Warning: auth:clear-user-cache failed" -ForegroundColor Yellow }

Write-Host "`n=== 3) Run ClientsSuperadminCanAddEditDeleteTest ===" -ForegroundColor Cyan
php artisan test --filter=ClientsSuperadminCanAddEditDeleteTest

if ($LASTEXITCODE -eq 0) {
    Write-Host "`nOK: Cache cleared and tests passed." -ForegroundColor Green
} else {
    Write-Host "`nFAIL: See output above." -ForegroundColor Red
}
exit $LASTEXITCODE
