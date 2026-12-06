# Full Laravel + Vite reset and stabilize (Windows)
# Run when you see 500 errors, cache issues, or unstable runtime.
# Usage: .\scripts\reset-and-stabilize.ps1

$ErrorActionPreference = "Stop"
$ProjectRoot = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
Set-Location $ProjectRoot

Write-Host "=== App CRM: Full reset and stabilize ===" -ForegroundColor Cyan
Write-Host ""

# Phase 1: Kill ports 8000, 5173
Write-Host "[Phase 1] Killing processes on ports 8000, 5173..." -ForegroundColor Yellow
try {
    npx --yes kill-port 8000 5173 2>$null
    Write-Host "  Done." -ForegroundColor Green
} catch {
    Write-Host "  (kill-port failed or nothing to kill)" -ForegroundColor Gray
}

# Phase 2: Full cache purge
Write-Host "[Phase 2] Full Laravel cache purge..." -ForegroundColor Yellow
php artisan optimize:clear
Get-ChildItem -Path bootstrap/cache -ErrorAction SilentlyContinue | Remove-Item -Recurse -Force -ErrorAction SilentlyContinue
Get-ChildItem -Path storage/framework/cache -ErrorAction SilentlyContinue | Remove-Item -Recurse -Force -ErrorAction SilentlyContinue
Get-ChildItem -Path storage/framework/sessions -ErrorAction SilentlyContinue | Remove-Item -Recurse -Force -ErrorAction SilentlyContinue
Get-ChildItem -Path storage/framework/views -ErrorAction SilentlyContinue | Remove-Item -Recurse -Force -ErrorAction SilentlyContinue
Write-Host "  Done." -ForegroundColor Green

# Phase 3: Rebuild Laravel caches (correctly)
Write-Host "[Phase 3] Rebuilding Laravel caches..." -ForegroundColor Yellow
php artisan config:cache
php artisan route:cache
php artisan view:cache
Write-Host "  Done." -ForegroundColor Green

# Phase 4: Database
Write-Host "[Phase 4] Database migrate..." -ForegroundColor Yellow
php artisan migrate --force
Write-Host "  Done." -ForegroundColor Green

Write-Host ""
Write-Host "Reset complete. Start the app with: php artisan serve --port=8000" -ForegroundColor Cyan
Write-Host "Use ONLY port 8000 (no Vite dev server needed when VITE_USE_BUILD=true)." -ForegroundColor Gray
Write-Host ""
