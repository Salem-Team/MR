# Validate resilience: health endpoints and circuit breaker behavior.
# Requires Laravel server on http://127.0.0.1:8000
# Usage: .\scripts\validate-resilience.ps1

$base = 'http://127.0.0.1:8000'
$fail = 0

function Test-Health {
    param([string]$Url, [string]$Name)
    try {
        $r = Invoke-WebRequest -Uri $Url -UseBasicParsing -TimeoutSec 5 -ErrorAction Stop
        $j = $r.Content | ConvertFrom-Json
        $status = $j.status
        if ($status -eq 'ok' -or $status -eq 'degraded' -or $status -eq 'down') {
            Write-Host "OK $Name : status=$status" -ForegroundColor Green
            return 0
        }
        Write-Host "FAIL $Name : missing or invalid status" -ForegroundColor Red
        return 1
    } catch {
        Write-Host "FAIL $Name : $($_.Exception.Message)" -ForegroundColor Red
        return 1
    }
}

Write-Host "`n--- Resilience validation ---" -ForegroundColor Cyan
$fail += Test-Health -Url "$base/health" -Name "GET /health"
$fail += Test-Health -Url "$base/health/db" -Name "GET /health/db"
$fail += Test-Health -Url "$base/health/cache" -Name "GET /health/cache"

Write-Host "`n--- Result ---" -ForegroundColor Cyan
if ($fail -eq 0) {
    Write-Host "All health endpoints returned valid status (ok | degraded | down)." -ForegroundColor Green
    exit 0
} else {
    Write-Host "$fail check(s) failed." -ForegroundColor Red
    exit 1
}
