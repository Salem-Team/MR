<#
  Enables and starts Windows OpenSSH Authentication Agent (fixes error 1058 when service is Disabled).
  If not admin, re-launches itself elevated (UAC prompt once).
#>
$ErrorActionPreference = 'Stop'
$isAdmin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole(
  [Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $isAdmin) {
  Start-Process -FilePath powershell.exe -Verb RunAs -ArgumentList @(
    '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "`"$PSCommandPath`""
  ) | Out-Null
  exit 0
}

$svc = Get-Service -Name ssh-agent -ErrorAction Stop
if ($svc.StartType -eq 'Disabled') {
  & sc.exe config ssh-agent start= demand | Out-Null
}
Set-Service -Name ssh-agent -StartupType Manual
Start-Service -Name ssh-agent
Get-Service ssh-agent | Format-Table Name, Status, StartType -AutoSize
Write-Host "`nLoad key once per session (or add to profile):"
Write-Host "  ssh-add `$env:USERPROFILE\.ssh\id_ed25519_server"
Write-Host "Then: ssh my-server"
Write-Host "`nApply SSH config from repo: .\deployment\Apply-WindowsSshConfig.ps1"
