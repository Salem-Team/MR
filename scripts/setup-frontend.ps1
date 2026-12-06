# Install frontend deps then build. Usage: powershell -ExecutionPolicy Bypass -File scripts/setup-frontend.ps1

$ErrorActionPreference = "Continue"
Set-Location $PSScriptRoot\..

Write-Host "Installing dependencies (npm install)..." -ForegroundColor Cyan
$out = & npm install 2>&1; $out | Out-Host; $installExit = $LASTEXITCODE
if ($installExit -ne 0) {
    if ($out -match "Invalid Version") {
        Write-Host "Removing package-lock.json and retrying..." -ForegroundColor Yellow
        Remove-Item -Force package-lock.json -ErrorAction SilentlyContinue
        $out2 = & npm install 2>&1; $out2 | Out-Host; $installExit = $LASTEXITCODE
    }
    if ($installExit -ne 0) { exit $installExit }
}

Write-Host "Building (npm run build)..." -ForegroundColor Cyan
$buildOut = & npm run build 2>&1; $buildOut | Out-Host
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

Write-Host "Done. Frontend ready." -ForegroundColor Green
