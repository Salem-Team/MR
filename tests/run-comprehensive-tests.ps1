# تشغيل تيست شامل على النظام — يكتب النتيجة في tests/output/test-report.txt
# Run from project root: .\tests\run-comprehensive-tests.ps1   or   pwsh -File tests/run-comprehensive-tests.ps1

$ErrorActionPreference = "Continue"
$projectRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
if (-not (Test-Path "$projectRoot\artisan")) { $projectRoot = (Get-Location).Path }
Set-Location $projectRoot

$outDir = Join-Path $projectRoot "tests\output"
if (-not (Test-Path $outDir)) { New-Item -ItemType Directory -Path $outDir -Force | Out-Null }
$reportPath = Join-Path $outDir "test-report.txt"
$report = @()
$report += "=========================================="
$report += "  تقرير التيست الشامل - Comprehensive Test Report"
$report += "  " + (Get-Date -Format "yyyy-MM-dd HH:mm:ss")
$report += "=========================================="

# 1) Unit tests
$report += ""
$report += "--- Unit Tests ---"
try {
    $u = php artisan test tests/Unit 2>&1
    $report += $u
} catch { $report += "Unit tests error: $_" }

# 2) Feature – CRUD & Auth
$report += ""
$report += "--- Feature: CRUD & Auth (Project, Client, Task, Employee, Login, API) ---"
try {
    $f = php artisan test tests/Feature/ProjectModuleTest.php tests/Feature/ClientModuleTest.php tests/Feature/TaskModuleTest.php tests/Feature/HR/EmployeeModuleTest.php tests/Feature/LoginTest.php tests/Feature/Api/PriorityCrudApiTest.php tests/Feature/PriorityCrudWebTest.php 2>&1
    $report += $f
} catch { $report += "Feature CRUD/Auth error: $_" }

# 3) Feature – أخرى
$report += ""
$report += "--- Feature: Other (Routes, Permissions, etc.) ---"
try {
    $f2 = php artisan test tests/Feature/WebRoutingTest.php tests/Feature/RolesAndPermissionsVerificationTest.php tests/Feature/PermissionDeniedTest.php 2>&1
    $report += $f2
} catch { $report += "Feature other error: $_" }

# 4) Feature – Finance & HR
$report += ""
$report += "--- Feature: Finance & HR ---"
try {
    $f3 = php artisan test tests/Feature/Finance tests/Feature/HR 2>&1
    $report += $f3
} catch { $report += "Feature Finance/HR error: $_" }

# 5) Feature – Notifications
$report += ""
$report += "--- Feature: Notifications (NotificationSystemTest, NotificationStressTest) ---"
try {
    $fNotif = php artisan test tests/Feature/NotificationSystemTest.php tests/Feature/NotificationStressTest.php 2>&1
    $report += $fNotif
} catch { $report += "Notification tests error: $_" }

$report += ""
$report += "=========================================="
$report += "  End of Report"
$report += "=========================================="

$report | Out-File -FilePath $reportPath -Encoding utf8
Write-Host "Report written to: $reportPath"
Get-Content $reportPath -Tail 80
