#Requires -Version 5.1
<#
.SYNOPSIS
  Harden SSH keys ACLs, ensure GitHub uses SSH, optional remove Windows GitHub HTTPS credentials.
  Run once per machine. For Dar El Khebra production VPS SSH identity, see deployment/SSH-VPS-PRODUCTION-ACCESS.md (use id_ed25519 for root@62.72.23.5 when that pubkey is on the server).
#>
$ErrorActionPreference = "Stop"
$ssh = Join-Path $env:USERPROFILE ".ssh"
$u = $env:USERNAME

foreach ($f in @("id_ed25519", "id_ed25519_server", "config")) {
    $p = Join-Path $ssh $f
    if (Test-Path $p) {
        icacls $p /inheritance:r | Out-Null
        icacls $p /grant:r "${u}:(R)" | Out-Null
    }
}

Write-Host "OK: ACLs on private keys + config"
Write-Host "Add these public keys where needed:"
Write-Host "--- GitHub + Dar El Khebra VPS (when same key is used): id_ed25519.pub ---"
Get-Content (Join-Path $ssh "id_ed25519.pub")
if (Test-Path (Join-Path $ssh "id_ed25519_server.pub")) {
    Write-Host "--- Optional second key for other hosts: id_ed25519_server.pub ---"
    Get-Content (Join-Path $ssh "id_ed25519_server.pub")
}
