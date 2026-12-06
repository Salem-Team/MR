# Full system verification - run 2-3 times to ensure no errors.
# Usage: .\scripts\run-full-verification.ps1
# Optional: .\scripts\run-full-verification.ps1 -Runs 3

param(
    [int]$Runs = 1
)

$ErrorActionPreference = "Stop"
$ProjectRoot = if ($PSScriptRoot) { Join-Path $PSScriptRoot ".." } else { Get-Location }
Set-Location $ProjectRoot

$failed = $false

for ($r = 1; $r -le $Runs; $r++) {
    Write-Host ""
    Write-Host "=== Verification run $r of $Runs ===" -ForegroundColor Cyan
    Write-Host ""

    # 1) Laravel config
    Write-Host "[1/5] php artisan config:clear" -ForegroundColor Gray
    php artisan config:clear 2>&1
    if ($LASTEXITCODE -ne 0) { Write-Host "  FAILED" -ForegroundColor Red; $failed = $true } else { Write-Host "  OK" -ForegroundColor Green }

    # 2) System verify
    Write-Host "[2/5] php artisan system:verify" -ForegroundColor Gray
    php artisan system:verify 2>&1
    if ($LASTEXITCODE -ne 0) { Write-Host "  FAILED" -ForegroundColor Red; $failed = $true } else { Write-Host "  OK" -ForegroundColor Green }

    # 3) Route list (smoke)
    Write-Host "[3/5] php artisan route:list --path=api" -ForegroundColor Gray
    php artisan route:list --path=api 2>&1 | Select-Object -First 8
    if ($LASTEXITCODE -ne 0) { Write-Host "  FAILED" -ForegroundColor Red; $failed = $true } else { Write-Host "  OK" -ForegroundColor Green }

    # 4) Frontend build
    Write-Host "[4/5] npm run build" -ForegroundColor Gray
    npm run build 2>&1
    if ($LASTEXITCODE -ne 0) { Write-Host "  FAILED" -ForegroundColor Red; $failed = $true } else { Write-Host "  OK" -ForegroundColor Green }

    # 5) Lint (optional)
    Write-Host "[5/5] npm run lint" -ForegroundColor Gray
    npm run lint 2>&1
    if ($LASTEXITCODE -ne 0) { Write-Host "  Lint had warnings/errors" -ForegroundColor Yellow } else { Write-Host "  OK" -ForegroundColor Green }

    Write-Host ""
}

if ($failed) {
    Write-Host "One or more checks failed. Fix errors and run again." -ForegroundColor Red
    exit 1
}
Write-Host "All verification runs passed." -ForegroundColor Green
exit 0
