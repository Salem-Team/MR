# إعادة تشغيل احترافية: إيقاف المنافذ الشائعة، مسح كاش Laravel، بناء Vite، ثم Laravel على 8000
# الاستخدام: من PowerShell:  .\deployment\restart-local-8000.ps1
$ErrorActionPreference = 'Continue'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

Write-Host '==> إيقاف العمليات على المنافذ (8000–8010، Vite، إلخ)...' -ForegroundColor Cyan
foreach ($port in 8000..8010) {
    Get-NetTCPConnection -LocalPort $port -ErrorAction SilentlyContinue | ForEach-Object {
        $procId = $_.OwningProcess
        if ($procId -and $procId -gt 4) {
            Write-Host "   إيقاف PID $procId (منفذ $port)"
            Stop-Process -Id $procId -Force -ErrorAction SilentlyContinue
        }
    }
}
foreach ($port in 5173, 5174, 3000, 8080) {
    Get-NetTCPConnection -LocalPort $port -ErrorAction SilentlyContinue | ForEach-Object {
        $procId = $_.OwningProcess
        if ($procId -and $procId -gt 4) {
            Write-Host "   إيقاف PID $procId (منفذ $port)"
            Stop-Process -Id $procId -Force -ErrorAction SilentlyContinue
        }
    }
}

Write-Host '==> مسح كاش Laravel...' -ForegroundColor Cyan
php artisan optimize:clear
php artisan config:clear
php artisan view:clear
php artisan route:clear
php artisan event:clear

Write-Host '==> بناء الواجهة (Vite → public/build)...' -ForegroundColor Cyan
npm run build
if ($LASTEXITCODE -ne 0) {
    Write-Host 'فشل npm run build' -ForegroundColor Red
    exit $LASTEXITCODE
}

Write-Host '==> تشغيل الخادم: http://127.0.0.1:8000 (الواجهة من الملفات المبنية)' -ForegroundColor Green
php artisan serve --host=127.0.0.1 --port=8000
