# تشغيل MariaDB محلياً (بيانات المشروع: storage/app/mariadb_data)
# يُستخدم إذا لم تُثبّت خدمة Windows لـ MariaDB/MySQL.
$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
$ini = Join-Path $root 'storage\app\mariadb_data\my.ini'
if (-not (Test-Path -LiteralPath $ini)) {
    Write-Error "Missing $ini — run mysql_install_db first (see deployment notes)."
}
$mysqld = 'C:\Program Files\MariaDB 12.2\bin\mysqld.exe'
if (-not (Test-Path -LiteralPath $mysqld)) {
    Write-Error "MariaDB not found at $mysqld — adjust path or install MariaDB.Server (winget)."
}
$listening = Get-NetTCPConnection -LocalPort 3306 -State Listen -ErrorAction SilentlyContinue
if ($listening) {
    Write-Host 'Port 3306 already in use — MariaDB/MySQL likely running.'
    exit 0
}
Start-Process -FilePath $mysqld -ArgumentList "--defaults-file=$ini" -WindowStyle Minimized
Write-Host 'Started mysqld. Wait a few seconds then: php artisan migrate:status'
