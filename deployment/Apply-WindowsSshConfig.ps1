#Requires -Version 5.1
<#
  Applies deployment/windows-ssh-config-recommended to $env:USERPROFILE\.ssh\config
  Run once from PowerShell (outside restricted sandboxes):  .\deployment\Apply-WindowsSshConfig.ps1
#>
$ErrorActionPreference = 'Stop'
$repoRoot = Split-Path -Parent $PSScriptRoot
$src = Join-Path $repoRoot 'deployment\windows-ssh-config-recommended'
$destDir = Join-Path $env:USERPROFILE '.ssh'
$dest = Join-Path $destDir 'config'
if (-not (Test-Path $src)) { throw "Missing: $src" }
if (-not (Test-Path $destDir)) { New-Item -ItemType Directory -Path $destDir | Out-Null }
Copy-Item -LiteralPath $src -Destination $dest -Force
Write-Host "Wrote: $dest"
icacls $dest | Out-Null
Write-Host "Test: ssh -o BatchMode=yes -o ConnectTimeout=10 my-server echo ok"
