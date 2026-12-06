# Push dar-elkhebra to GitHub — run in an interactive terminal (Cursor / PowerShell).
# 1) SSH: add C:\Users\hpp\.ssh\id_ed25519.pub to GitHub → Settings → SSH keys
# 2) Or HTTPS: sign in when Git Credential Manager prompts (browser)

$ErrorActionPreference = "Stop"
$repo = "c:\Users\hpp\Desktop\dar-elkhebra-crm"
$git = "C:\Program Files\Git\bin\git.exe"
if (-not (Test-Path $git)) { $git = "git" }

$useSsh = $args -contains "-ssh" -or $args -contains "--ssh"
if ($useSsh) {
    $env:GIT_SSH_COMMAND = "ssh -i C:/Users/hpp/.ssh/id_ed25519 -o IdentitiesOnly=yes"
    & $git -C $repo remote set-url origin "git@github.com:Salem-Team/dar-elkhebra.git"
    Write-Host "Using SSH (id_ed25519)..."
} else {
    Remove-Item Env:\GIT_SSH_COMMAND -ErrorAction SilentlyContinue
    & $git -C $repo remote set-url origin "https://github.com/Salem-Team/dar-elkhebra.git"
    Write-Host "Using HTTPS (Credential Manager will prompt if needed)..."
}

& $git -C $repo push -u origin main
