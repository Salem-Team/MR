#!/usr/bin/env bash
# Sync production supervisor queue worker config to atomic layout (current/artisan).
# Safe to run on every deploy and after rollback — uses current/ symlink, never a release SHA.
#
# Usage (on VPS as root):
#   DEPLOY_ROOT=/var/www/dar-elkhebra bash deployment/scripts/sync-production-queue-supervisor.sh
#   DEPLOY_ROOT=/var/www/dar-elkhebra bash deployment/scripts/sync-production-queue-supervisor.sh --restart
set -euo pipefail

DEPLOY_ROOT="${DEPLOY_ROOT:-${DEPLOY_PATH:-/var/www/dar-elkhebra}}"
RESTART="${1:-}"
CONF_SRC="${CONF_SRC:-$DEPLOY_ROOT/current/deployment/supervisor-laravel-worker-vps.conf}"
CONF_DEST="${CONF_DEST:-/etc/supervisor/conf.d/laravel-worker.conf}"

log() { echo "[$(date -Iseconds)] $*"; }

[[ -f "$CONF_SRC" ]] || { echo "::error::Supervisor template missing: $CONF_SRC" >&2; exit 1; }
[[ -d "$DEPLOY_ROOT/current" ]] || { echo "::error::Atomic current/ missing under $DEPLOY_ROOT" >&2; exit 1; }

mkdir -p "$DEPLOY_ROOT/shared/storage/logs"
touch "$DEPLOY_ROOT/shared/storage/logs/worker.log" 2>/dev/null || true
chown www-data:www-data "$DEPLOY_ROOT/shared/storage/logs/worker.log" 2>/dev/null || true

cp "$CONF_SRC" "$CONF_DEST"
log "Installed $CONF_DEST from $CONF_SRC"

if command -v supervisorctl &>/dev/null; then
  supervisorctl reread
  supervisorctl update
  if [[ "$RESTART" == "--restart" ]]; then
    log "Restarting laravel-worker:* ..."
    supervisorctl restart laravel-worker:* 2>/dev/null || supervisorctl start laravel-worker:* 2>/dev/null || true
  fi
  supervisorctl status laravel-worker:* 2>/dev/null || true
else
  log "supervisorctl not found — config written only"
fi

log "Production queue supervisor sync complete"
