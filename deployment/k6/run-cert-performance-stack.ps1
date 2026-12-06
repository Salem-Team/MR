#Requires -Version 5.1
<#
.SYNOPSIS
  k6 certification against one high-concurrency URL (Docker Nginx+PHP-FPM, Octane, etc.). No php artisan serve.

.PARAMETER BaseUrl
  e.g. http://127.0.0.1:8080

.PARAMETER PlateauVus
  Peak VUs (10, 50, 100).

.PARAMETER PoolCount
  QA users (usually equals PlateauVus). Seed QaCertificationUsersSeeder first.
#>
param(
    [string] $BaseUrl = 'http://127.0.0.1:8080',
    [int] $PlateauVus = 100,
    [int] $PoolCount = 100,
    [string] $ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
)

$ErrorActionPreference = 'Stop'
Set-Location $ProjectRoot

$base = $BaseUrl.TrimEnd('/')
$deadline = (Get-Date).AddSeconds(60)
$up = $false
while ((Get-Date) -lt $deadline) {
    try {
        $r = Invoke-WebRequest -Uri "$base/ping" -UseBasicParsing -TimeoutSec 3
        if ($r.StatusCode -eq 200) { $up = $true; break }
    } catch { }
    Start-Sleep -Milliseconds 400
}
if (-not $up) {
    throw "No response on $base/ping within 60s."
}

$env:LOAD_TEST_RELAX_API_LOGIN = 'true'
php artisan config:clear 2>$null | Out-Null

$k6Args = @(
    'run',
    '-e', "BASE_URL=$base",
    '-e', "K6_BASE_URL_POOL=$base",
    '-e', 'K6_CERT_MODE=1',
    '-e', 'K6_MULTI_USER=1',
    "-e", "K6_POOL_COUNT=$PoolCount",
    '-e', 'K6_POOL_PASSWORD=QaSuper_Cert_2026!',
    "-e", "K6_PLATEAU_VUS=$PlateauVus",
    '-e', 'API_EMAIL=qa.super@tenant.example.test',
    '-e', 'API_PASSWORD=QaSuper_Cert_2026!',
    'scripts/load-test-api-v1.js'
)
& k6 @k6Args
exit $LASTEXITCODE
