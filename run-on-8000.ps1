# تشغيل الباك والفرونت على المنفذ 8000 فقط (بدون Vite منفصل)
# استخدم localhost فقط لتوحيد البيئة وتجنب 500 و CORS — افتح http://localhost:8000

$ErrorActionPreference = "Stop"
Set-Location $PSScriptRoot

Write-Host "Clearing caches..." -ForegroundColor Cyan
php artisan optimize:clear 2>&1 | Out-Null

Write-Host "Starting server on http://localhost:8000" -ForegroundColor Green
Write-Host "Open in browser: http://localhost:8000 (single port, no 127.0.0.1)" -ForegroundColor Yellow
php artisan serve --port=8000 --host=localhost
