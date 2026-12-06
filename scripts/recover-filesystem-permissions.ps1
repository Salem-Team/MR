# Laravel filesystem + cache recovery (Windows)
# Run: powershell -ExecutionPolicy Bypass -File scripts/recover-filesystem-permissions.ps1

$ErrorActionPreference = "Stop"
$root = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
if (-not $root) { $root = (Get-Location).Path }
Set-Location $root

$user = $env:USERNAME
if (-not $user) { $user = "Everyone" }

Write-Host "=== 1) Kill PHP and Node processes ===" -ForegroundColor Cyan
Get-Process -Name php -ErrorAction SilentlyContinue | Stop-Process -Force -ErrorAction SilentlyContinue
Get-Process -Name node -ErrorAction SilentlyContinue | Stop-Process -Force -ErrorAction SilentlyContinue
Start-Sleep -Seconds 2
Write-Host "   Done." -ForegroundColor Green

Write-Host "`n=== 2) Grant full control to current user on storage and bootstrap/cache ===" -ForegroundColor Cyan
foreach ($dir in @("storage", "bootstrap\cache")) {
    $path = Join-Path $root $dir
    if (Test-Path $path) {
        try {
            icacls $path /grant "${user}:(OI)(CI)F" /T /Q 2>$null
            Write-Host "   $dir : OK" -ForegroundColor Green
        } catch {
            Write-Host "   $dir : Warning - $($_.Exception.Message)" -ForegroundColor Yellow
        }
    }
}

Write-Host "`n=== 3) Delete all cache files in bootstrap/cache (keep .gitignore) ===" -ForegroundColor Cyan
$cacheDir = Join-Path $root "bootstrap\cache"
$gitignorePath = Join-Path $cacheDir ".gitignore"
Get-ChildItem -Path $cacheDir -File -ErrorAction SilentlyContinue | Where-Object { $_.FullName -ne $gitignorePath } | ForEach-Object {
    try {
        Remove-Item $_.FullName -Force -ErrorAction Stop
    } catch {
        Write-Host "   Failed: $($_.Name)" -ForegroundColor Yellow
    }
}
Write-Host "   Done." -ForegroundColor Green

Write-Host "`n=== 4) Clean storage/framework/cache ===" -ForegroundColor Cyan
$cacheData = Join-Path $root "storage\framework\cache\data"
if (Test-Path $cacheData) {
    Get-ChildItem -Path $cacheData -Recurse -ErrorAction SilentlyContinue | Remove-Item -Force -Recurse -ErrorAction SilentlyContinue
    Get-ChildItem -Path $cacheData -Directory -ErrorAction SilentlyContinue | Remove-Item -Force -Recurse -ErrorAction SilentlyContinue
}
Write-Host "   Done." -ForegroundColor Green

Write-Host "`n=== 5) Clean storage/framework/views ===" -ForegroundColor Cyan
$viewsDir = Join-Path $root "storage\framework\views"
if (Test-Path $viewsDir) {
    Get-ChildItem -Path $viewsDir -File -ErrorAction SilentlyContinue | Remove-Item -Force -ErrorAction SilentlyContinue
}
Write-Host "   Done." -ForegroundColor Green

Write-Host "`n=== 6) Clean storage/framework/sessions ===" -ForegroundColor Cyan
$sessionsDir = Join-Path $root "storage\framework\sessions"
if (Test-Path $sessionsDir) {
    Get-ChildItem -Path $sessionsDir -File -ErrorAction SilentlyContinue | Remove-Item -Force -ErrorAction SilentlyContinue
}
Write-Host "   Done." -ForegroundColor Green

Write-Host "`n=== 7) Rebuild app state (artisan) ===" -ForegroundColor Cyan
php artisan optimize:clear 2>&1 | Out-Null
php artisan config:clear 2>&1 | Out-Null
php artisan route:clear 2>&1 | Out-Null
php artisan cache:clear 2>&1 | Out-Null
php artisan view:clear 2>&1 | Out-Null
Write-Host "   Done." -ForegroundColor Green

Write-Host "`n=== Done. Run: php artisan serve --port=8000 ===" -ForegroundColor Green
