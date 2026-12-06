# تثبيت نظيف وبناء الفرونت (لتجنب ENOTEMPTY: أغلِق Cursor/المصطلحات الأخرى ثم شغّل من PowerShell)
# الاستخدام: powershell -ExecutionPolicy Bypass -File scripts/clean-install-and-build.ps1

$ErrorActionPreference = "Stop"
$root = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
if (-not $root) { $root = (Get-Location).Path }
Set-Location $root

Write-Host "=== إغلاق المنافذ 5173, 8000, 8001 ===" -ForegroundColor Cyan
foreach ($port in @(8000, 5173, 8001)) {
    $conn = Get-NetTCPConnection -LocalPort $port -ErrorAction SilentlyContinue
    if ($conn) {
        $conn.OwningProcess | Sort-Object -Unique | ForEach-Object {
            if ($_ -gt 0) { Stop-Process -Id $_ -Force -ErrorAction SilentlyContinue; Write-Host "  أوقفت العملية $_ على المنفذ $port" }
        }
    }
}

Write-Host "`n=== مسح كاش Laravel ===" -ForegroundColor Cyan
php artisan optimize:clear 2>$null

Write-Host "`n=== حذف node_modules (قد يستغرق وقتاً) ===" -ForegroundColor Cyan
if (Test-Path "node_modules") {
    Remove-Item -Path "node_modules" -Recurse -Force -ErrorAction SilentlyContinue
    Start-Sleep -Seconds 2
    if (Test-Path "node_modules") {
        Write-Host "  تحذير: لم يُحذف node_modules بالكامل. أغلِق كل عمليات Node/المحرر ثم أعد التشغيل." -ForegroundColor Yellow
    } else {
        Write-Host "  تم حذف node_modules." -ForegroundColor Green
    }
} else {
    Write-Host "  لا يوجد node_modules." -ForegroundColor Gray
}

Write-Host "`n=== تثبيت الحزم (npm install --legacy-peer-deps) ===" -ForegroundColor Cyan
npm install --legacy-peer-deps
if ($LASTEXITCODE -ne 0) {
    Write-Host "فشل npm install. راجع الأخطاء أعلاه." -ForegroundColor Red
    exit 1
}

Write-Host "`n=== بناء الفرونت (npm run build) ===" -ForegroundColor Cyan
npm run build
if ($LASTEXITCODE -ne 0) {
    Write-Host "فشل البناء. راجع الأخطاء أعلاه." -ForegroundColor Red
    exit 1
}

Write-Host "`n=== تم بنجاح. لتشغيل المشروع: php artisan serve --port=8000 ===" -ForegroundColor Green
Write-Host "أو: npm run dev:fresh (فرونت + باك معاً)" -ForegroundColor Gray
