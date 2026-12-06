# Push to GitHub using token from environment (secure — token never stored in repo)
# Usage:
#   $env:GITHUB_TOKEN = "ghp_YourTokenHere"
#   .\scripts\push-to-github.ps1
# Or one-liner: $env:GITHUB_TOKEN="ghp_xxx"; .\scripts\push-to-github.ps1

$ErrorActionPreference = "Stop"
$repoRoot = Split-Path -Parent $PSScriptRoot
$remote = "https://github.com/Salem-Team/dar-elkhebra.git"

if (-not $env:GITHUB_TOKEN) {
    Write-Host "Set GITHUB_TOKEN first (token is not stored in any file):" -ForegroundColor Yellow
    Write-Host '  $env:GITHUB_TOKEN = "ghp_YourTokenHere"' -ForegroundColor Gray
    Write-Host "  .\scripts\push-to-github.ps1" -ForegroundColor Gray
    exit 1
}

Push-Location $repoRoot
try {
    $urlWithToken = "https://$($env:GITHUB_TOKEN)@github.com/Salem-Team/dar-elkhebra.git"
    & "C:\Program Files\Git\cmd\git.exe" remote set-url origin $urlWithToken
    & "C:\Program Files\Git\cmd\git.exe" push -u origin main
} finally {
    & "C:\Program Files\Git\cmd\git.exe" remote set-url origin $remote
    Pop-Location
}
Write-Host "Push done. Remote URL reset (token not saved)." -ForegroundColor Green
