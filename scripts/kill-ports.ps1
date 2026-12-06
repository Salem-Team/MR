# إغلاق العمليات على منافذ المشروع: Laravel 800/8000/8001، Vite 5173، Reverb 8080 (إن وُجد)
# الاستخدام: powershell -ExecutionPolicy Bypass -File scripts/kill-ports.ps1

$ErrorActionPreference = "SilentlyContinue"
$ports = @(800, 8000, 8001, 5173, 8080)
$killed = 0

foreach ($port in $ports) {
    $conn = Get-NetTCPConnection -LocalPort $port -ErrorAction SilentlyContinue
    if ($conn) {
        $pids = $conn.OwningProcess | Sort-Object -Unique
        foreach ($pid in $pids) {
            if ($pid -gt 0) {
                Stop-Process -Id $pid -Force -ErrorAction SilentlyContinue
                Write-Host "تم إيقاف العملية $pid على المنفذ $port"
                $killed++
            }
        }
    }
}

# احتياطي ويندوز: أحياناً لا يظهر LISTENING في Get-NetTCPConnection بينما netstat يرى المنفذ (مثلاً Vite على 5173).
$ns = netstat -ano 2>$null
if ($ns) {
    foreach ($port in $ports) {
        foreach ($line in $ns) {
            if ($line -match ":$port\s+\S+\s+LISTENING\s+(\d+)") {
                $npid = [int]$Matches[1]
                if ($npid -gt 0) {
                    Stop-Process -Id $npid -Force -ErrorAction SilentlyContinue
                    Write-Host "تم إيقاف العملية $npid (netstat) على المنفذ $port"
                    $killed++
                }
            }
        }
    }
}

if ($killed -eq 0) {
    Write-Host "لا توجد عمليات تعمل على المنافذ $($ports -join ', ')."
} else {
    Write-Host "تم تحرير المنافذ."
}
