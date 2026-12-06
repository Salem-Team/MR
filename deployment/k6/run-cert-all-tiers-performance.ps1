#Requires -Version 5.1
<#
  k6 tiers 10 → 50 → 100 against Docker performance stack (or Octane).
  Prereq: seed QA pool — docker exec -e QA_SEED_K6_POOL=true dek_perf_web php artisan db:seed --class=QaCertificationUsersSeeder --force
#>
param(
    [string] $BaseUrl = 'http://127.0.0.1:8080'
)

$ErrorActionPreference = 'Stop'
$scriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$runner = Join-Path $scriptDir 'run-cert-performance-stack.ps1'
$log = Join-Path (Resolve-Path (Join-Path $scriptDir '..\..')).Path 'storage\logs\k6-cert-perf-all-tiers.log'
$stamp = Get-Date -Format 'o'
"=== $stamp perf tiers BaseUrl=$BaseUrl ===" | Out-File -FilePath $log -Append -Encoding utf8

foreach ($vus in @(10, 50, 100)) {
    "Tier VUs=$vus" | Out-File -FilePath $log -Append -Encoding utf8
    & powershell -NoProfile -ExecutionPolicy Bypass -File $runner `
        -BaseUrl $BaseUrl -PlateauVus $vus -PoolCount $vus
    $code = $LASTEXITCODE
    "Exit code: $code" | Out-File -FilePath $log -Append -Encoding utf8
    if ($code -ne 0) {
        Write-Host "Tier $vus failed with exit $code — see $log"
        exit $code
    }
}

Write-Host "All perf-stack tiers completed. Log: $log"
exit 0
