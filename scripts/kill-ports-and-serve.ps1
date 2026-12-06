# تحرير المنافذ 8000 و 5173 ثم تشغيل Laravel على المنفذ 8000
# الاستخدام: .\scripts\kill-ports-and-serve.ps1  أو  npm run serve:8000

$ErrorActionPreference = "SilentlyContinue"
$ports = @(8000, 5173, 8001)

foreach ($port in $ports) {
    $conn = Get-NetTCPConnection -LocalPort $port -ErrorAction SilentlyContinue
    if ($conn) {
        $pids = $conn.OwningProcess | Sort-Object -Unique
        foreach ($pid in $pids) {
            if ($pid -gt 0) {
                Write-Host "إيقاف العملية $pid على المنفذ $port"
                Stop-Process -Id $pid -Force -ErrorAction SilentlyContinue
            }
        }
    }
}
Write-Host "تم تحرير المنافذ. تشغيل السيرفر على http://127.0.0.1:8000"
Set-Location $PSScriptRoot\..
php artisan serve --port=8000
