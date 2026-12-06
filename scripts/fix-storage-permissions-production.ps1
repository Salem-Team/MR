# Production: ensure storage and bootstrap/cache are writable (no process kill, no cache clear).
# Run after deploy or when seeing "Failed to open stream" / permission 500s.
# Usage: powershell -ExecutionPolicy Bypass -File scripts/fix-storage-permissions-production.ps1

$ErrorActionPreference = "Continue"
$root = if ($PSScriptRoot) { Split-Path -Parent $PSScriptRoot } else { Get-Location }
if (-not (Test-Path (Join-Path $root "artisan"))) { $root = Get-Location }
Set-Location $root

$user = $env:USERNAME
if (-not $user) { $user = "Everyone" }

$dirs = @("storage", "storage\framework", "storage\framework\cache", "storage\framework\cache\data",
          "storage\framework\sessions", "storage\framework\views", "storage\logs", "storage\app",
          "storage\app\public", "bootstrap\cache")

Write-Host "=== Production: ensure writable (storage + bootstrap/cache) ===" -ForegroundColor Cyan
foreach ($dir in $dirs) {
    $path = Join-Path $root $dir
    if (-not (Test-Path $path)) {
        New-Item -ItemType Directory -Path $path -Force | Out-Null
        Write-Host "  Created: $dir" -ForegroundColor Green
    }
    try {
        icacls $path /grant "${user}:(OI)(CI)F" /T /Q 2>$null
        Write-Host "  OK: $dir" -ForegroundColor Green
    } catch {
        Write-Host "  Warning $dir : $($_.Exception.Message)" -ForegroundColor Yellow
    }
}
Write-Host "=== Done ===" -ForegroundColor Green
