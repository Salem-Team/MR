# إعادة تثبيت التبعيات وتشغيل الفرونت
# شغّل من PowerShell بعد إغلاق Cursor وجميع الطرفيات.
# الاستخدام: powershell -ExecutionPolicy Bypass -File scripts/reinstall-and-run-frontend.ps1

$ErrorActionPreference = "Stop"
$root = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
Set-Location $root

Write-Host "[1] إيقاف عمليات Node والمنافذ 5173, 8000..."
Get-Process -Name node -ErrorAction SilentlyContinue | Stop-Process -Force -ErrorAction SilentlyContinue
& "$root\scripts\kill-ports.ps1" 2>$null
Start-Sleep -Seconds 2

Write-Host "[2] حذف node_modules و package-lock.json..."
Remove-Item -Recurse -Force node_modules -ErrorAction SilentlyContinue
Remove-Item -Force package-lock.json -ErrorAction SilentlyContinue
Start-Sleep -Seconds 2

Write-Host "[3] npm install --legacy-peer-deps..."
npm install --legacy-peer-deps
if ($LASTEXITCODE -ne 0) { Write-Host "فشل npm install"; exit 1 }

Write-Host "[4] تشغيل Vite (الفرونت)..."
Write-Host "افتح المتصفح على http://localhost:8000 بعد تشغيل الباك: php artisan serve --port=8000"
Write-Host ""
node node_modules/vite/bin/vite.js
