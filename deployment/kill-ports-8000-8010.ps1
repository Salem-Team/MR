# إيقاف أي عملية تستمع على المنافذ 8000–8010
$ErrorActionPreference = 'SilentlyContinue'
foreach ($port in 8000..8010) {
    Get-NetTCPConnection -LocalPort $port -ErrorAction SilentlyContinue | ForEach-Object {
        $procId = $_.OwningProcess
        if ($procId -and $procId -gt 4) {
            Write-Host "Stopping PID $procId (port $port)"
            Stop-Process -Id $procId -Force -ErrorAction SilentlyContinue
        }
    }
}
Write-Host 'Done.'
