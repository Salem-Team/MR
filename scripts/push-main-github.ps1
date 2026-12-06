#Requires -Version 5.1
<#
.SYNOPSIS
  Drives `git push` to Salem-Team/dar-elkhebra (branch main) using a short-lived PAT in $env:GITHUB_TOKEN only.

.NOTES
  - Revoke any exposed PAT: https://github.com/settings/tokens
  - Do not commit tokens. After push: Remove-Item Env:GITHUB_TOKEN
  - Usage:
      cd <repo-root>
      $env:GITHUB_TOKEN = '<new_pat_with_repo_scope>'
      .\scripts\push-main-github.ps1
#>
$ErrorActionPreference = 'Stop'

if (-not $env:GITHUB_TOKEN -or -not $env:GITHUB_TOKEN.Trim()) {
    Write-Error @"
GITHUB_TOKEN is not set. In this repo root, run:
  `$env:GITHUB_TOKEN = '<your_pat>'
  .\scripts\push-main-github.ps1
Then revoke the PAT on GitHub if it was ever pasted in an insecure place.
"@
    exit 1
}

$repoRoot = Split-Path -Parent $PSScriptRoot
$git = 'git'
if (Test-Path 'C:\Program Files\Git\bin\git.exe') {
    $git = 'C:\Program Files\Git\bin\git.exe'
}

$token = $env:GITHUB_TOKEN.Trim()
$pushUrl = "https://x-access-token:${token}@github.com/Salem-Team/dar-elkhebra.git"

try {
    Write-Host 'Pushing main to origin (HTTPS + PAT)...' -ForegroundColor Cyan
    & $git -C $repoRoot push $pushUrl main
    if ($LASTEXITCODE -ne 0) {
        exit $LASTEXITCODE
    }
    Write-Host 'Done. Verify: git status -sb (should not show ahead of origin/main)' -ForegroundColor Green
}
finally {
    Remove-Item Env:GITHUB_TOKEN -ErrorAction SilentlyContinue
}
