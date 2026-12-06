# Safe deploy: push to GitHub, then SSH to server — DB backup first, then git pull + build.
# Same behavior as run-push-and-safe-deploy.bat (calls deployment/scripts/push-and-safe-deploy.sh via Git Bash).
#
# Optional env vars (inherited by bash): BRANCH, SERVER_USER, SERVER_HOST, APP_DIR, SSH_KEY, RUN_MIGRATIONS, DRY_RUN
# Example:
#   $env:SERVER_HOST = "your.server.ip"
#   $env:RUN_MIGRATIONS = "0"
#   .\run-push-and-safe-deploy.ps1

$ErrorActionPreference = "Stop"
Set-Location $PSScriptRoot

$scriptPath = Join-Path $PSScriptRoot "deployment\scripts\push-and-safe-deploy.sh"
if (-not (Test-Path $scriptPath)) {
    Write-Error "Missing script: $scriptPath"
    exit 1
}

$bashCandidates = @(
    "${env:ProgramFiles}\Git\bin\bash.exe",
    "${env:ProgramFiles(x86)}\Git\bin\bash.exe"
)
$bash = $bashCandidates | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $bash) {
    $gitBash = Get-Command bash -ErrorAction SilentlyContinue
    if ($gitBash) { $bash = $gitBash.Source }
}
if (-not $bash) {
    Write-Error "Git Bash not found. Install Git for Windows or add bash to PATH."
    exit 1
}

if (-not $env:DRY_RUN) { $env:DRY_RUN = "0" }
$env:AUTO_COMMIT = if ($env:AUTO_COMMIT) { $env:AUTO_COMMIT } else { "1" }
$env:COMMIT_MESSAGE = if ($env:COMMIT_MESSAGE) { $env:COMMIT_MESSAGE } else { "chore: auto commit before safe deploy" }
if (-not $env:RUN_MIGRATIONS) { $env:RUN_MIGRATIONS = "1" }

Write-Host "============================================================" -ForegroundColor Cyan
Write-Host " run-push-and-safe-deploy" -ForegroundColor Cyan
Write-Host " - Push to GitHub (verify origin matches local)" -ForegroundColor Gray
Write-Host " - Server: DB backup then git pull + composer/npm/build + migrate" -ForegroundColor Gray
Write-Host " - Migrations: RUN_MIGRATIONS=1 (default); set RUN_MIGRATIONS=0 to skip" -ForegroundColor Gray
Write-Host "============================================================" -ForegroundColor Cyan

& $bash $scriptPath
exit $LASTEXITCODE
