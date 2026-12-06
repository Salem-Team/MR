# Validate that the exception handler never returns empty response.
# Run with Laravel server on http://127.0.0.1:8000 (e.g. php artisan serve --port=8000).
# Usage: .\scripts\validate-exception-handler.ps1

$base = 'http://127.0.0.1:8000'
$fail = 0

function Test-Response {
    param([string]$Url, [string]$Name)
    try {
        $r = Invoke-WebRequest -Uri $Url -UseBasicParsing -TimeoutSec 10 -ErrorAction Stop
        $len = $r.RawContentLength
        if ($len -eq 0 -or $r.Content -eq '') {
            Write-Host "FAIL $Name : empty body" -ForegroundColor Red
            return 1
        }
        Write-Host "OK $Name : $($r.StatusCode) length=$len" -ForegroundColor Green
        return 0
    } catch {
        # Even errors should have a response body if our handler ran
        if ($_.Exception.Response) {
            $stream = $_.Exception.Response.GetResponseStream()
            if ($stream) {
                $reader = New-Object System.IO.StreamReader($stream)
                $body = $reader.ReadToEnd()
                $reader.Close()
                if ($body -and $body.Trim() -ne '') {
                    Write-Host "OK $Name : error response has body (length $($body.Length))" -ForegroundColor Green
                    return 0
                }
            }
        }
        Write-Host "FAIL $Name : $($_.Exception.Message)" -ForegroundColor Red
        return 1
    }
}

Write-Host "`n--- Exception handler validation ---" -ForegroundColor Cyan
$fail += Test-Response -Url $base -Name "GET /"
$fail += Test-Response -Url "$base/ping" -Name "GET /ping"
$fail += Test-Response -Url "$base/nonexistent-route-404" -Name "GET 404"
$fail += Test-Response -Url "$base/api/nonexistent" -Name "GET api 404"

Write-Host "`n--- Result ---" -ForegroundColor Cyan
if ($fail -eq 0) {
    Write-Host "All checks passed. System never returned empty response." -ForegroundColor Green
    exit 0
} else {
    Write-Host "$fail check(s) failed." -ForegroundColor Red
    exit 1
}
