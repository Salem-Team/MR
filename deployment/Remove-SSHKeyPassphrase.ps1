<#
  Interactive: removes passphrase from id_ed25519_server so ssh-agent is not required.
  Run in normal PowerShell:  .\deployment\Remove-SSHKeyPassphrase.ps1
  You will be prompted for the CURRENT passphrase; leave NEW passphrase empty.
#>
$ErrorActionPreference = 'Stop'
$key = Join-Path $env:USERPROFILE '.ssh\id_ed25519_server'
if (-not (Test-Path $key)) { throw "Missing private key: $key" }
Write-Host "Starting ssh-keygen (you will be prompted for old passphrase; new passphrase = empty [Enter twice])..."
& ssh-keygen -p -f $key
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
Write-Host "Done. Test: ssh -o BatchMode=yes my-server echo ok"
