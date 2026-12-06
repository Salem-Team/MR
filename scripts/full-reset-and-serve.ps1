# FULL RESET — Complete clean, rebuild caches, then serve on 8000.
# Use when you see random 500s, cache corruption, or unstable runtime.
# Usage: powershell -ExecutionPolicy Bypass -File .\scripts\full-reset-and-serve.ps1

$ErrorActionPreference = "Stop"
$Root = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
Set-Location $Root

Write-Host "=== FULL RESET ===" -ForegroundColor Magenta
Write-Host "[1] Killing 8000, 5173..." -ForegroundColor Cyan
npx kill-port 8000 5173 2>$null
Start-Sleep -Seconds 2

Write-Host "[2] Laravel optimize:clear + manual purge..." -ForegroundColor Cyan
php artisan optimize:clear 2>&1 | Out-Null
Get-ChildItem -Path "bootstrap\cache" -Force -ErrorAction SilentlyContinue | Remove-Item -Recurse -Force -ErrorAction SilentlyContinue
Remove-Item -Path "storage\framework\cache\data\*" -Recurse -Force -ErrorAction SilentlyContinue
Remove-Item -Path "storage\framework\sessions\*" -Recurse -Force -ErrorAction SilentlyContinue
Remove-Item -Path "storage\framework\views\*" -Recurse -Force -ErrorAction SilentlyContinue

Write-Host "[3] Rebuild Laravel cache (config, route, view)..." -ForegroundColor Cyan
php artisan config:cache 2>&1 | Out-Null
php artisan route:cache 2>&1 | Out-Null
php artisan view:cache 2>&1 | Out-Null

Write-Host "[4] Start server on http://localhost:8000..." -ForegroundColor Green
Write-Host "Open: http://localhost:8000 (single port, no 127.0.0.1)" -ForegroundColor Yellow
php artisan serve --port=8000 --host=localhost
