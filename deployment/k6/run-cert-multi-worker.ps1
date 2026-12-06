#Requires -Version 5.1
<#
.SYNOPSIS
  Starts N Laravel `php artisan serve` processes (parallelism) + optional host metrics + k6 cert load.

.DESCRIPTION
  `php artisan serve` handles one request at a time per process. For concurrent VUs, run one server per
  worker and pass K6_BASE_URL_POOL (handled by scripts/load-test-api-v1.js).

  Set LOAD_TEST_RELAX_API_LOGIN=true for the worker processes so route throttle does not 429 logins.

.PARAMETER WorkerCount
  Number of PHP built-in servers (and pool entries). Use >= peak VUs for best latency.

.PARAMETER StartPort
  First port; workers use StartPort .. StartPort+WorkerCount-1

.PARAMETER PlateauVus
  k6 K6_PLATEAU_VUS (e.g. 10, 50, 100)

.PARAMETER PoolCount
  k6 K6_POOL_COUNT (unique QA users; seed with QA_SEED_K6_POOL=true)

.EXAMPLE
  .\deployment\k6\run-cert-multi-worker.ps1 -WorkerCount 20 -StartPort 8100 -PlateauVus 100 -PoolCount 100
#>
param(
    [int] $WorkerCount = 16,
    [int] $StartPort = 8100,
    [int] $PlateauVus = 100,
    [int] $PoolCount = 100,
    [string] $ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
)

$ErrorActionPreference = 'Stop'
Set-Location $ProjectRoot

$env:LOAD_TEST_RELAX_API_LOGIN = 'true'
php artisan config:clear 2>$null | Out-Null

$pids = New-Object System.Collections.Generic.List[int]
$urls = @()
for ($i = 0; $i -lt $WorkerCount; $i++) {
    $port = $StartPort + $i
    $psi = New-Object System.Diagnostics.ProcessStartInfo
    $psi.FileName = 'php'
    $psi.Arguments = "artisan serve --host=127.0.0.1 --port=$port"
    $psi.WorkingDirectory = $ProjectRoot
    $psi.UseShellExecute = $false
    $psi.CreateNoWindow = $true
    $psi.EnvironmentVariables['LOAD_TEST_RELAX_API_LOGIN'] = 'true'
    $p = [System.Diagnostics.Process]::Start($psi)
    if ($null -ne $p) { $pids.Add($p.Id) | Out-Null }
    $base = "http://127.0.0.1:$port"
    $deadline = (Get-Date).AddSeconds(45)
    $up = $false
    while ((Get-Date) -lt $deadline) {
        try {
            $r = Invoke-WebRequest -Uri "$base/ping" -UseBasicParsing -TimeoutSec 2
            if ($r.StatusCode -eq 200) {
                $up = $true
                break
            }
        } catch { }
        Start-Sleep -Milliseconds 250
    }
    if (-not $up) {
        throw "Worker on port $port did not respond on /ping within 45s."
    }
    $urls += $base
    Start-Sleep -Milliseconds 120
}

$pool = $urls -join ','
$metricsDir = Join-Path $ProjectRoot 'storage\logs'
if (-not (Test-Path $metricsDir)) { New-Item -ItemType Directory -Path $metricsDir | Out-Null }
$metricsFile = Join-Path $metricsDir ("k6-host-metrics-{0:yyyyMMdd-HHmmss}.log" -f (Get-Date))
$dbSqlitePath = Join-Path $ProjectRoot 'database\database.sqlite'

try {

    $sampleScript = {
        param($path, $sqlitePath)
        while ($true) {
            $ts = Get-Date -Format 'o'
            try {
                $cpu = (Get-Counter '\Processor(_Total)\% Processor Time' -SampleInterval 1 -MaxSamples 1).CounterSamples.CookedValue
            } catch { $cpu = -1 }
            try {
                $os = Get-CimInstance Win32_OperatingSystem
                $usedMb = [math]::Round(($os.TotalVisibleMemorySize - $os.FreePhysicalMemory) / 1024, 0)
                $totalMb = [math]::Round($os.TotalVisibleMemorySize / 1024, 0)
            } catch {
                $usedMb = -1
                $totalMb = -1
            }
            $dbBytes = -1
            if ($sqlitePath -and (Test-Path -LiteralPath $sqlitePath)) {
                try {
                    $dbBytes = (Get-Item -LiteralPath $sqlitePath).Length
                } catch { $dbBytes = -1 }
            }
            "${ts} cpu_percent=$cpu ram_used_mb=$usedMb ram_total_mb=$totalMb sqlite_db_bytes=$dbBytes" | Out-File -FilePath $path -Append -Encoding utf8
            Start-Sleep -Seconds 2
        }
    }
    $job = Start-Job -ScriptBlock $sampleScript -ArgumentList $metricsFile, $dbSqlitePath

    $k6Args = @(
        'run',
        '-e', "BASE_URL=$($urls[0])",
        '-e', "K6_BASE_URL_POOL=$pool",
        '-e', 'K6_CERT_MODE=1',
        '-e', 'K6_MULTI_USER=1',
        "-e", "K6_POOL_COUNT=$PoolCount",
        '-e', 'K6_POOL_PASSWORD=QaSuper_Cert_2026!',
        "-e", "K6_PLATEAU_VUS=$PlateauVus",
        '-e', 'API_EMAIL=qa.super@tenant.example.test',
        '-e', 'API_PASSWORD=QaSuper_Cert_2026!'
    )
    $envFile = Join-Path $ProjectRoot '.env'
    if ((Test-Path $envFile) -and (Select-String -Path $envFile -Pattern '^\s*DB_CONNECTION\s*=\s*sqlite\s*$' -Quiet)) {
        $k6Args += '-e', 'K6_DB_SQLITE=1'
        Write-Host '[k6] DB_CONNECTION=sqlite — using relaxed p95 for parallel workers (use MySQL for strict <500ms).'
    }
    $k6Args += 'scripts/load-test-api-v1.js'
    & k6 @k6Args
    $k6Exit = $LASTEXITCODE
} finally {
    if ($null -ne $job) {
        Stop-Job $job -ErrorAction SilentlyContinue
        Remove-Job $job -Force -ErrorAction SilentlyContinue
    }
    foreach ($procId in $pids) {
        try {
            Stop-Process -Id $procId -Force -ErrorAction SilentlyContinue
        } catch { }
    }
}

Write-Host "Host metrics log: $metricsFile"
exit $k6Exit
