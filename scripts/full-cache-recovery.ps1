# Full system cache recovery script (PowerShell)
# Run from project root: .\scripts\full-cache-recovery.ps1
# Use when: changes not reflecting, stale UI, permission/CRUD issues, or after role/permission changes.

$ErrorActionPreference = "Stop"
Set-Location $PSScriptRoot\..

Write-Host "=== Backend cache clear ===" -ForegroundColor Cyan
php artisan system:cache-clear
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

Write-Host "`n=== Optional: clear build/frontend cache (uncomment to run) ===" -ForegroundColor Cyan
# Remove-Item -Recurse -Force node_modules\.vite -ErrorAction SilentlyContinue
# Remove-Item -Recurse -Force public\build -ErrorAction SilentlyContinue
# npm ci
# npm run build

Write-Host "`nDone. Next: hard-reload the app (Ctrl+Shift+R) or clear browser storage for the site." -ForegroundColor Green
