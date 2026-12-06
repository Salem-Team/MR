# إصلاح أصول الفرونت: تحرير المنافذ، تثبيت التبعيات، بناء الـ build
# إذا ظهر خطأ ENOTEMPTY: أغلق Cursor/VS Code وجميع الطرفيات ثم شغّل السكربت من PowerShell جديد.
# الاستخدام: powershell -ExecutionPolicy Bypass -File scripts/fix-and-build-assets.ps1

$ErrorActionPreference = "Stop"
$root = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
Set-Location $root

Write-Host "[1/4] إيقاف عمليات المنافذ 5173, 8000, 8001..."
& "$root\scripts\kill-ports.ps1"

Write-Host "[2/4] إيقاف أي عملية node قد تقفل node_modules..."
Get-Process -Name node -ErrorAction SilentlyContinue | Stop-Process -Force -ErrorAction SilentlyContinue
Start-Sleep -Seconds 2

# إذا استمر خطأ ENOTEMPTY: احذف node_modules يدوياً ثم شغّل السكربت مرة أخرى (أو ألغِ التعليق على السطر التالي).
# if (Test-Path "node_modules") { Remove-Item -Recurse -Force node_modules }

Write-Host "[3/4] تثبيت التبعيات (npm install)..."
npm install --legacy-peer-deps
if ($LASTEXITCODE -ne 0) {
    Write-Host "فشل npm install. إن ظهر ENOTEMPTY: أغلق Cursor وكل الطرفيات ثم أعد التشغيل."
    exit 1
}

Write-Host "[4/4] بناء أصول الفرونت (npm run build)..."
node node_modules/vite/bin/vite.js build
if ($LASTEXITCODE -ne 0) {
    Write-Host "فشل البناء. راجع الأخطاء أعلاه."
    exit 1
}

Write-Host "تم. حدّث الصفحة على http://localhost:8000"
exit 0
