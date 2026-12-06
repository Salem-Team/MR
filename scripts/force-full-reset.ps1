# FORCE FULL ENVIRONMENT RESET - Zero cache, clean state, production-grade.
# Run from project root: .\scripts\force-full-reset.ps1
# Use -SkipKill to skip killing processes (e.g. nothing is running).

param(
    [switch]$SkipKill,
    [switch]$NoStart   # Do not start servers after reset (only clean + install + build)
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
                foreach ($l in $line) {
                    $parts = $l -split '\s+'
                    $last = $parts[-1]
                    if ($last -match '^\d+$') { $ids += [int]$last }
                }
                $ids = $ids | Sort-Object -Unique
            }
        } catch {}
    }
    return $ids
}

Write-Host ""
Write-Host "=== FORCE FULL CLEAN RESET (ZERO CACHE) ===" -ForegroundColor Red
Write-Host ""

# ========== PHASE 1: STOP ALL RUNNING PROCESSES ==========
Write-Host "[Phase 1] Stopping ALL processes and freeing ports..." -ForegroundColor Cyan
if (-not $SkipKill) {
    $killed = 0
    foreach ($port in $PortsToFree) {
        $pids = Get-ProcessIdsOnPort $port
        foreach ($procId in $pids) {
            if ($procId -gt 0) {
                try {
                    Stop-Process -Id $procId -Force -ErrorAction SilentlyContinue
                    Write-Host "  Killed process $procId on port $port" -ForegroundColor Yellow
                    $killed++
                } catch {}
            }
        }
    }
    if ($killed -eq 0) { Write-Host "  No processes found on ports $($PortsToFree -join ', ')." -ForegroundColor Gray }
    else { Write-Host "  Ports $($PortsToFree -join ', ') freed." -ForegroundColor Gray }
} else {
    Write-Host "  Skipped ( -SkipKill )." -ForegroundColor Gray
}
Write-Host ""

# ========== PHASE 2: FULL CACHE CLEAN (AGGRESSIVE) ==========
Write-Host "[Phase 2] FULL cache clean (backend + build artifacts)..." -ForegroundColor Cyan

# Backend Laravel - clear ALL caches first (before deleting anything)
php artisan system:cache-clear 2>&1
if ($LASTEXITCODE -ne 0) { Write-Host "  Warning: system:cache-clear exit $LASTEXITCODE" -ForegroundColor Yellow }
php artisan config:clear 2>&1 | Out-Null
php artisan route:clear 2>&1 | Out-Null
php artisan view:clear 2>&1 | Out-Null
php artisan cache:clear 2>&1 | Out-Null
Write-Host "  Backend cache cleared." -ForegroundColor Gray

# Bootstrap .tmp
$bootstrapCache = Join-Path $ProjectRoot "bootstrap\cache"
if (Test-Path $bootstrapCache) {
    Get-ChildItem -Path $bootstrapCache -Filter "*.tmp" -ErrorAction SilentlyContinue | Remove-Item -Force -ErrorAction SilentlyContinue
    Write-Host "  Bootstrap *.tmp removed." -ForegroundColor Gray
}

# BUILD ARTIFACTS - DELETE EVERYTHING
$toDelete = @(
    (Join-Path $ProjectRoot "public\build"),
    (Join-Path $ProjectRoot "dist"),
    (Join-Path $ProjectRoot "node_modules\.vite"),
    (Join-Path $ProjectRoot "node_modules\.cache"),
    (Join-Path $ProjectRoot ".cache"),
    (Join-Path $ProjectRoot ".vite"),
    (Join-Path $ProjectRoot ".eslintcache"),
    (Join-Path $ProjectRoot "node_modules")
)
foreach ($d in $toDelete) {
    if (Test-Path $d) {
        try {
            Remove-Item -Recurse -Force $d -ErrorAction Stop
            Write-Host "  Deleted: $d" -ForegroundColor Gray
        } catch {
            Write-Host "  Warning: Could not delete $d - $($_.Message)" -ForegroundColor Yellow
        }
    }
}
# package-lock.json removal (Windows rollup optional deps fix - forces clean resolution)
$lockFile = Join-Path $ProjectRoot "package-lock.json"
if (Test-Path $lockFile) {
    Remove-Item -Force $lockFile
    Write-Host "  Deleted: package-lock.json (clean reinstall)" -ForegroundColor Gray
}
Write-Host ""

# ========== PHASE 3: CLEAN INSTALL ==========
Write-Host "[Phase 3] Clean install (npm install + build)..." -ForegroundColor Cyan
npm install 2>&1
if ($LASTEXITCODE -ne 0) {
    Write-Host "  FATAL: npm install failed." -ForegroundColor Red
    exit $LASTEXITCODE
}
npm run build 2>&1
if ($LASTEXITCODE -ne 0) {
    Write-Host "  FATAL: npm run build failed." -ForegroundColor Red
    exit $LASTEXITCODE
}
Write-Host "  Clean install + build OK." -ForegroundColor Green
Write-Host ""

# ========== PHASE 4: FRESH START (optional) ==========
if (-not $NoStart) {
    Write-Host "[Phase 4] Starting backend and frontend servers..." -ForegroundColor Cyan
    Start-Process powershell -ArgumentList "-NoExit", "-Command", "cd '$ProjectRoot'; php artisan serve --port=8000" -WindowStyle Minimized
    Start-Sleep -Seconds 2
    Start-Process powershell -ArgumentList "-NoExit", "-Command", "cd '$ProjectRoot'; npm run dev" -WindowStyle Minimized
    Write-Host "  Backend (8000) and frontend (5173) started in new windows." -ForegroundColor Gray
    Write-Host ""
}

# ========== PHASE 5: VERIFICATION ==========
Write-Host "[Phase 5] Verification (MANDATORY):" -ForegroundColor Cyan
Write-Host "  1. Open http://localhost:8000" -ForegroundColor White
Write-Host "  2. Visit http://localhost:8000/dev/clear-storage (clears localStorage, sessionStorage, IndexedDB)" -ForegroundColor White
Write-Host "  3. Hard reload: Ctrl+Shift+R" -ForegroundColor White
Write-Host "  4. Confirm: latest code visible, NO console errors, NO old cached data" -ForegroundColor White
Write-Host ""
php artisan system:verify 2>&1
Write-Host ""
Write-Host "=== FORCE FULL RESET COMPLETE ===" -ForegroundColor Green
Write-Host ""
