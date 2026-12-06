# FULL ENVIRONMENT RESET - DevOps / System Cleanup
# Stops all dev processes, frees ports, clears ALL cache, reinstalls deps, rebuilds.
# Run from project root: .\scripts\full-reset-env.ps1
# Requires: PowerShell, PHP, Node.js, npm

param(
    [switch]$SkipKill   # Skip killing processes (use if nothing is running)
)

$ErrorActionPreference = "Stop"
$ProjectRoot = if ($PSScriptRoot) { Join-Path $PSScriptRoot ".." } else { Get-Location }
Set-Location $ProjectRoot

$PortsToFree = @(8000, 5173, 3000, 8001)

function Get-ProcessIdsOnPort($port) {
    $ids = @()
    try {
        $conn = Get-NetTCPConnection -LocalPort $port -ErrorAction SilentlyContinue
        if ($conn) { $ids = $conn.OwningProcess | Sort-Object -Unique }
    } catch {}
    if ($ids.Count -eq 0) {
        try {
            $line = netstat -ano | findstr ":$port "
            if ($line) {
                $parts = $line -split '\s+'
                $last = $parts[-1]
                if ($last -match '^\d+$') { $ids = @([int]$last) }
            }
        } catch {}
    }
    return $ids
}

Write-Host ""
Write-Host "=== FULL ENVIRONMENT RESET ===" -ForegroundColor Red
Write-Host ""

# ========== PHASE 1: STOP ALL RUNNING PROCESSES ==========
Write-Host "[Phase 1] Stopping processes and freeing ports..." -ForegroundColor Cyan
if (-not $SkipKill) {
    foreach ($port in $PortsToFree) {
        $pids = Get-ProcessIdsOnPort $port
        foreach ($procId in $pids) {
            if ($procId -gt 0) {
                try {
                    Stop-Process -Id $procId -Force -ErrorAction SilentlyContinue
                    Write-Host "  Killed process $procId on port $port" -ForegroundColor Yellow
                } catch {}
            }
        }
    }
    Write-Host "  Ports $($PortsToFree -join ', ') cleared." -ForegroundColor Gray
} else {
    Write-Host "  Skipped ( -SkipKill )." -ForegroundColor Gray
}
Write-Host ""

# ========== PHASE 2: FULL CACHE CLEAN ==========
Write-Host "[Phase 2] Backend + Build cache clean..." -ForegroundColor Cyan

# Backend
php artisan system:cache-clear
if ($LASTEXITCODE -ne 0) { Write-Host "  Warning: system:cache-clear had exit code $LASTEXITCODE" -ForegroundColor Yellow }
php artisan config:clear 2>$null
php artisan route:clear 2>$null
php artisan view:clear 2>$null
php artisan cache:clear 2>$null
Write-Host "  Backend cache cleared." -ForegroundColor Gray

# Bootstrap .tmp
$bootstrapCache = Join-Path $ProjectRoot "bootstrap\cache"
if (Test-Path $bootstrapCache) {
    Get-ChildItem -Path $bootstrapCache -Filter "*.tmp" -ErrorAction SilentlyContinue | Remove-Item -Force -ErrorAction SilentlyContinue
    Write-Host "  Bootstrap .tmp removed." -ForegroundColor Gray
}

# Frontend: DELETE node_modules, .vite, public\build, .cache
$buildDir = Join-Path $ProjectRoot "public\build"
$viteDir = Join-Path $ProjectRoot "node_modules\.vite"
$nodeDir = Join-Path $ProjectRoot "node_modules"
$cacheDirs = @(
    (Join-Path $ProjectRoot ".cache"),
    (Join-Path $ProjectRoot "node_modules\.cache")
)

if (Test-Path $buildDir) { Remove-Item -Recurse -Force $buildDir; Write-Host "  Deleted public\build" -ForegroundColor Gray }
if (Test-Path $viteDir) { Remove-Item -Recurse -Force $viteDir; Write-Host "  Deleted node_modules\.vite" -ForegroundColor Gray }
foreach ($d in $cacheDirs) {
    if (Test-Path $d) { Remove-Item -Recurse -Force $d -ErrorAction SilentlyContinue; Write-Host "  Deleted $d" -ForegroundColor Gray }
}
if (Test-Path $nodeDir) {
    Write-Host "  Deleting node_modules (this may take 2-5 minutes)..." -ForegroundColor Yellow
    Remove-Item -Recurse -Force $nodeDir
    Write-Host "  Deleted node_modules" -ForegroundColor Gray
}

Write-Host ""

# ========== PHASE 3: CLEAN INSTALL ==========
Write-Host "[Phase 3] Clean install (npm ci + build)..." -ForegroundColor Cyan
npm ci
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
npm run build
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
Write-Host "  npm ci + build OK." -ForegroundColor Gray
Write-Host ""

# ========== PHASE 4 & 5: INSTRUCTIONS ==========
Write-Host "[Phase 4] Start servers (run in two terminals):" -ForegroundColor Cyan
Write-Host "  Terminal 1:  php artisan serve --port=8000" -ForegroundColor White
Write-Host "  Terminal 2:  npm run dev" -ForegroundColor White
Write-Host ""
Write-Host "[Phase 5] Verification:" -ForegroundColor Cyan
Write-Host "  1. Open http://localhost:8000" -ForegroundColor White
Write-Host "  2. Visit http://localhost:8000/dev/clear-storage to clear browser storage (localStorage, sessionStorage, IndexedDB)" -ForegroundColor White
Write-Host "  3. Hard reload (Ctrl+Shift+R)" -ForegroundColor White
Write-Host "  4. Confirm latest code changes are visible and no console errors" -ForegroundColor White
Write-Host ""
Write-Host "FULL RESET COMPLETE." -ForegroundColor Green
Write-Host ""
