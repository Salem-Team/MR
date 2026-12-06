# NUCLEAR CACHE PURGE - Total reset for production incident recovery
# Run from project root: .\scripts\nuclear-cache-purge.ps1
# Options:
#   -NukeNode   : remove .vite + public\build, then npm ci + npm run build
#   -FullNode   : remove node_modules + .vite + public\build, then npm ci + npm run build (full reinstall)
# Close IDE/php artisan serve before running to avoid "Access is denied" on bootstrap/cache.

param(
    [switch]$NukeNode,   # Also remove node_modules\.vite and public\build; then npm ci + npm run build
    [switch]$FullNode    # Also remove node_modules; full reinstall + rebuild (use when cache/deps are corrupted)
)

$ErrorActionPreference = "Stop"
$ProjectRoot = if ($PSScriptRoot) { Join-Path $PSScriptRoot ".." } else { Get-Location }
Set-Location $ProjectRoot

Write-Host "=== NUCLEAR CACHE PURGE ===" -ForegroundColor Red
Write-Host ""

# 1. Backend: Artisan cache clear
Write-Host "[1/4] Backend: system:cache-clear" -ForegroundColor Cyan
php artisan system:cache-clear
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

# 2. Bootstrap cache: remove temp files (avoid Windows lock on packages.php by not deleting it unless necessary)
Write-Host "[2/4] Bootstrap cache: removing .tmp files" -ForegroundColor Cyan
$bootstrapCache = Join-Path $ProjectRoot "bootstrap\cache"
if (Test-Path $bootstrapCache) {
    Get-ChildItem -Path $bootstrapCache -Filter "*.tmp" -ErrorAction SilentlyContinue | Remove-Item -Force -ErrorAction SilentlyContinue
    Write-Host "  Done (kept packages.php/services.php to avoid file lock)" -ForegroundColor Gray
}

# 3. Optional: nuke frontend build caches (and optionally node_modules)
if ($FullNode) {
    Write-Host "[3/4] Frontend: FULL RESET - removing node_modules, .vite, public\build" -ForegroundColor Cyan
    $nodeDir = Join-Path $ProjectRoot "node_modules"
    $viteDir = Join-Path $ProjectRoot "node_modules\.vite"
    $buildDir = Join-Path $ProjectRoot "public\build"
    if (Test-Path $buildDir) { Remove-Item -Recurse -Force $buildDir; Write-Host "  Removed public\build" }
    if (Test-Path $viteDir) { Remove-Item -Recurse -Force $viteDir; Write-Host "  Removed node_modules\.vite" }
    if (Test-Path $nodeDir) { Remove-Item -Recurse -Force $nodeDir; Write-Host "  Removed node_modules" }
    Write-Host "  Running: npm ci" -ForegroundColor Gray
    npm ci
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
    Write-Host "  Running: npm run build" -ForegroundColor Gray
    npm run build
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
} elseif ($NukeNode) {
    Write-Host "[3/4] Frontend: removing .vite and public\build" -ForegroundColor Cyan
    $viteDir = Join-Path $ProjectRoot "node_modules\.vite"
    $buildDir = Join-Path $ProjectRoot "public\build"
    if (Test-Path $viteDir) { Remove-Item -Recurse -Force $viteDir; Write-Host "  Removed node_modules\.vite" }
    if (Test-Path $buildDir) { Remove-Item -Recurse -Force $buildDir; Write-Host "  Removed public\build" }
    Write-Host "  Running: npm ci" -ForegroundColor Gray
    npm ci
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
    Write-Host "  Running: npm run build" -ForegroundColor Gray
    npm run build
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
} else {
    Write-Host "[3/4] Frontend: skipped (use -NukeNode or -FullNode to clear and rebuild)" -ForegroundColor Gray
}

# 4. Instructions
Write-Host "[4/4] Next steps" -ForegroundColor Cyan
Write-Host "  - Hard reload the app (Ctrl+Shift+R) or clear site data for this origin (Storage > Clear site data)" -ForegroundColor White
Write-Host "  - Re-login so auth user cache is fresh" -ForegroundColor White
Write-Host ""
Write-Host "Nuclear purge complete." -ForegroundColor Green
