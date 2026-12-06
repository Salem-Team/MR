#Requires -Version 5.1
<#
  Runs k6 certification load for 10, 50, then 100 plateau VUs using run-cert-multi-worker.ps1.
  Bumps StartPort between tiers so worker processes do not collide.

  Prerequisites:
    QA pool:  $env:QA_SEED_K6_POOL = 'true'; php artisan db:seed --class=QaCertificationUsersSeeder --force
#>
param(
    [int] $BaseStartPort = 8400,
    [int] $MaxWorkers = 40
)

$ErrorActionPreference = 'Stop'
$scriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$runner = Join-Path $scriptDir 'run-cert-multi-worker.ps1'
$log = Join-Path (Resolve-Path (Join-Path $scriptDir '..\..')).Path 'storage\logs\k6-cert-all-tiers.log'
$stamp = Get-Date -Format 'o'
"=== $stamp cert all tiers start ===" | Out-File -FilePath $log -Append -Encoding utf8

$port = $BaseStartPort
foreach ($vus in @(10, 50, 100)) {
    $workers = [Math]::Min([Math]::Max($vus, 8), $MaxWorkers)
    "Tier VUs=$vus workers=$workers port=$port" | Out-File -FilePath $log -Append -Encoding utf8
    & powershell -NoProfile -ExecutionPolicy Bypass -File $runner `
        -WorkerCount $workers -StartPort $port -PlateauVus $vus -PoolCount $vus
    $code = $LASTEXITCODE
    "Exit code: $code" | Out-File -FilePath $log -Append -Encoding utf8
    if ($code -ne 0) {
        Write-Host "Tier $vus failed with exit $code — see $log"
        exit $code
    }
    $port += 80
}

Write-Host "All tiers completed. Log: $log"
exit 0
