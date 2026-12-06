# STABLE START — Single port (8000), no mixed environments, clean state.
# Use this script to start the app the same way every time and avoid 500/cache issues.
# Usage: .\scripts\stable-start.ps1   OR   powershell -ExecutionPolicy Bypass -File .\scripts\stable-start.ps1

$ErrorActionPreference = "Stop"
$Root = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
Set-Location $Root

Write-Host "[1/4] Killing processes on 8000, 5173..." -ForegroundColor Cyan
npx kill-port 8000 5173 2>$null
Start-Sleep -Seconds 2

Write-Host "[2/4] Clearing runtime caches (no config/route/view purge — use full-reset.ps1 for that)..." -ForegroundColor Cyan
php artisan cache:clear 2>$null
php artisan view:clear 2>$null

Write-Host "[3/4] Ensuring build exists..." -ForegroundColor Cyan
if (-not (Test-Path "public\build\manifest.json")) {
    Write-Host "public/build missing. Run: npm run build" -ForegroundColor Yellow
    exit 1
}

Write-Host "[4/4] Starting server on http://localhost:8000 (single port only)..." -ForegroundColor Green
Write-Host "Open in browser: http://localhost:8000" -ForegroundColor Yellow
Write-Host "Do NOT use 127.0.0.1 or another port to avoid CORS/cache inconsistency." -ForegroundColor Yellow
php artisan serve --port=8000 --host=localhost
