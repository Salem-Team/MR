# Windows: k6 ramp with JSON summary (run from repo root).
# Requires: k6 in PATH, network to BASE_URL.
#
#   $env:BASE_URL = "https://staging.example.com"
#   $env:LOAD_TEST_EMAIL = "user@example.com"
#   $env:LOAD_TEST_PASSWORD = "secret"
#   # Optional legacy: $env:API_TOKEN
#   .\deployment\load-test\run-bottleneck-with-report.ps1

$ErrorActionPreference = "Stop"
$Root = Resolve-Path (Join-Path $PSScriptRoot "..\..")
Set-Location $Root

if (-not $env:BASE_URL) {
    Write-Error "Set BASE_URL first."
}

$ts = [DateTime]::UtcNow.ToString("yyyyMMdd'T'HHmmss'Z'")
$artifacts = Join-Path $Root "deployment\load-test\artifacts\run-$ts"
New-Item -ItemType Directory -Force -Path $artifacts | Out-Null

$summaryJson = Join-Path $artifacts "k6-summary.json"
$stdoutLog = Join-Path $artifacts "k6-stdout.log"

$apiToken = if ($env:API_TOKEN) { $env:API_TOKEN } else { "" }
$ltEmail = if ($env:LOAD_TEST_EMAIL) { $env:LOAD_TEST_EMAIL } else { "" }
$ltPass = if ($env:LOAD_TEST_PASSWORD) { $env:LOAD_TEST_PASSWORD } else { "" }
if (-not $apiToken -and (-not $ltEmail -or -not $ltPass)) {
    Write-Warning "No API_TOKEN and no LOAD_TEST_EMAIL/PASSWORD — only /api/health + /ping (no CRM load)."
}

@(
    "BASE_URL=$($env:BASE_URL)"
    "API_TOKEN_SET=$(if ($apiToken) { 'yes' } else { 'no' })"
    "LOAD_TEST_LOGIN_SET=$(if ($ltEmail -and $ltPass) { 'yes' } else { 'no' })"
    "DATE_UTC=$([DateTime]::UtcNow.ToString('o'))"
) | Set-Content (Join-Path $artifacts "env-snapshot.txt")

Write-Host "==> Artifacts: $artifacts"

$k6Args = @(
    "run"
    "--summary-export", $summaryJson
    "--summary-trend-stats", "p(50),p(90),p(95),p(99),avg,min,max"
    "--summary-mode", "full"
    "-e", "BASE_URL=$($env:BASE_URL)"
    "-e", "API_TOKEN=$apiToken"
    "-e", "LOAD_TEST_EMAIL=$ltEmail"
    "-e", "LOAD_TEST_PASSWORD=$ltPass"
    (Join-Path $Root "deployment\k6\post-login-bottleneck-ramp.js")
)

& k6 @k6Args 2>&1 | Tee-Object -FilePath $stdoutLog

Write-Host "==> Wrote: $summaryJson"
Write-Host "==> On Linux VPS, collect infra metrics during test: bash deployment/load-test/collect-infra-metrics.sh"
