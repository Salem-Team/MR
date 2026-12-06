# Add GitHub Actions secrets for dar-elkhebra deploy (run once).
# Requires: gh CLI installed and logged in (gh auth login).
# Or add manually: Repo -> Settings -> Secrets and variables -> Actions.

$repo = "Salem-Team/dar-elkhebra"
$hostSecret = "62.72.23.5"
$userSecret = "root"

Write-Host "Adding REMOTE_HOST and REMOTE_USER to $repo..."
gh secret set REMOTE_HOST --repo $repo --body $hostSecret
gh secret set REMOTE_USER --repo $repo --body $userSecret

Write-Host ""
Write-Host "Now add SSH_PRIVATE_KEY manually:"
Write-Host "  1. Get your private key content (e.g. cat ~/.ssh/deploy_dar_elkhebra)"
Write-Host "  2. Repo -> Settings -> Secrets and variables -> Actions -> New repository secret"
Write-Host "     Name: SSH_PRIVATE_KEY"
Write-Host "     Value: paste the full private key (including -----BEGIN ... END-----)"
Write-Host ""
Write-Host "Or run: gh secret set SSH_PRIVATE_KEY --repo $repo < path/to/private_key"
