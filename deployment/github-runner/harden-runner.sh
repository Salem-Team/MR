#!/usr/bin/env bash
# Security hardening for self-hosted GitHub Actions runner on production VPS.
# Run AFTER install-runner.sh. Does NOT deploy application code.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
source "${SCRIPT_DIR}/labels.env"

RUNNER_USER="${RUNNER_USER:-github-runner}"
RUNNER_WORK_DIR="${RUNNER_WORK_DIR:-/var/lib/github-actions-runner}"

log() { echo "[harden-runner] $*"; }
die() { echo "[harden-runner] ERROR: $*" >&2; exit 1; }

[[ "$(id -u)" -eq 0 ]] || die "Run as root"

log "Restricting runner work directory permissions"
chmod 750 "${RUNNER_WORK_DIR}"
chown -R "${RUNNER_USER}:${RUNNER_USER}" "${RUNNER_WORK_DIR}"

log "Installing limited sudoers for deploy operations"
cat > /etc/sudoers.d/github-runner-deploy <<'SUDOERS'
# GitHub Actions runner — limited deploy commands only (no shell as root)
Defaults:github-runner !requiretty
github-runner ALL=(root) NOPASSWD: /var/www/dar-elkhebra/deploy.sh
github-runner ALL=(root) NOPASSWD: /var/www/dar-elkhebra-staging/deploy.sh
github-runner ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.4-fpm
github-runner ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm
github-runner ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.2-fpm
github-runner ALL=(root) NOPASSWD: /usr/bin/systemctl reload nginx
github-runner ALL=(root) NOPASSWD: /usr/bin/supervisorctl restart laravel-worker*
github-runner ALL=(root) NOPASSWD: /usr/bin/supervisorctl restart laravel-worker-staging*
SUDOERS
chmod 440 /etc/sudoers.d/github-runner-deploy
visudo -cf /etc/sudoers.d/github-runner-deploy || die "sudoers syntax invalid"

log "Hardening systemd service"
mkdir -p /etc/systemd/system/actions.runner.*.service.d 2>/dev/null || true
for unit in /etc/systemd/system/actions.runner.*.service; do
  [[ -f "$unit" ]] || continue
  d="${unit}.d"
  mkdir -p "$d"
  cat > "${d}/hardening.conf" <<'UNIT'
[Service]
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=strict
ProtectHome=read-only
ReadWritePaths=/var/lib/github-actions-runner /var/www/dar-elkhebra /var/www/dar-elkhebra-staging /var/backups/dar-elkhebra /tmp
RestrictRealtime=true
RestrictSUIDSGID=true
LockPersonality=true
MemoryDenyWriteExecute=false
UNIT
done
systemctl daemon-reload

log "Disable runner user login password"
passwd -l "${RUNNER_USER}" 2>/dev/null || true

log "Ensure .env files are not world-readable"
for envf in /var/www/dar-elkhebra/shared/.env /var/www/dar-elkhebra-staging/shared/.env; do
  [[ -f "$envf" ]] && chmod 640 "$envf" && chown root:www-data "$envf" 2>/dev/null || true
done

log "Hardening complete"
