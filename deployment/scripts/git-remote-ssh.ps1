#Requires -Version 5.1
<#
.SYNOPSIS
  يضبط origin على SSH ويستخدم مفتاحك فقط (بدون token في الأوامر).
  شغّل من PowerShell بعد إضافة id_ed25519.pub إلى حساب GitHub.

.USAGE
  .\deployment\scripts\git-remote-ssh.ps1
  git add -A && git commit -m "..."   # إن وجدت تغييرات
  git push -u origin main
#>
$ErrorActionPreference = "Stop"
$Key = Join-Path $env:USERPROFILE ".ssh\id_ed25519"
if (-not (Test-Path $Key)) { throw "Missing private key: $Key" }
$env:GIT_SSH_COMMAND = "ssh -i $Key -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new"
$Git = "C:\Program Files\Git\bin\git.exe"
if (-not (Test-Path $Git)) { $Git = "git" }
$Repo = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
if (-not (Test-Path (Join-Path $Repo ".git"))) {
  $Repo = "c:\Users\hpp\Desktop\dar-elkhebra-crm"
}
& $Git -C $Repo remote set-url origin "git@github.com:Salem-Team/dar-elkhebra.git"
Write-Host "origin is now SSH. Test with: ssh -i `"$Key`" -T git@github.com"
Write-Host "Then: & `"$Git`" -C `"$Repo`" push -u origin main"
