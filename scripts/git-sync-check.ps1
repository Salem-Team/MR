# Compare local HEAD with origin/main; fail if dirty or behind/ahead.
# Usage: .\scripts\git-sync-check.ps1
$ErrorActionPreference = 'Stop'
Set-Location (Split-Path $PSScriptRoot -Parent)

if (-not (git rev-parse --is-inside-work-tree 2>$null)) {
    Write-Error 'Not a git repository'
    exit 1
}

$dirty = git status --porcelain
if ($dirty) {
    Write-Error 'Working tree is dirty — commit or stash before parity check'
    git status -s
    exit 1
}

git fetch origin main 2>$null
$local = git rev-parse HEAD
$remote = git rev-parse origin/main
if ($local -ne $remote) {
    Write-Error "Local HEAD $local != origin/main $remote — push or pull"
    exit 1
}
Write-Host "OK: clean tree; HEAD matches origin/main ($local)"
