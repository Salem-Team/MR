#!/usr/bin/env bash
# =============================================================================
# CI/CD entrypoint — atomic Capistrano-style (default) or legacy in-place deploy.
# Atomic: releases/<sha>, shared/.env + storage, current → update nginx root to …/current/public
# Secrets: never passed here; use SSH keys from GitHub Actions only.
# =============================================================================
set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
export DEPLOY_PATH="${DEPLOY_PATH:-$REPO_ROOT}"
export DEPLOY_ROOT="${DEPLOY_ROOT:-$DEPLOY_PATH}"

if [[ "${DEPLOY_ATOMIC:-1}" != "0" ]] && [[ -f "$REPO_ROOT/deployment/deploy-atomic.sh" ]]; then
  exec bash "$REPO_ROOT/deployment/deploy-atomic.sh"
fi

# ----- Legacy in-place deploy (DEPLOY_ATOMIC=0) -----
cd "$DEPLOY_PATH" || { echo "::error::Deploy path missing: $DEPLOY_PATH"; exit 1; }

LOG_FILE="${DEPLOY_LOG:-$DEPLOY_PATH/storage/logs/deploy.log}"
mkdir -p "$(dirname "$LOG_FILE")" 2>/dev/null || true
exec > >(tee -a "$LOG_FILE") 2>&1

log() { echo "[$(date -Iseconds)] $*"; }
err() { echo "::error::$*"; }

reload_php_fpm() {
  for svc in php8.4-fpm php8.3-fpm php8.2-fpm php-fpm; do
    if systemctl is-active --quiet "$svc" 2>/dev/null; then
      log "systemctl reload $svc (graceful)..."
      systemctl reload "$svc"
      return 0
    fi
  done
  log "No php*-fpm systemd unit found; skip PHP-FPM reload"
}

reload_nginx() {
  if command -v nginx &>/dev/null; then
    nginx -t 2>/dev/null && systemctl reload nginx 2>/dev/null && log "nginx reloaded" || log "nginx reload skipped"
  fi
}

verify_deploy_health() {
  if ! command -v curl &>/dev/null; then
    log "curl missing; skip HTTP health verify"
    return 0
  fi
  local base="${DEPLOY_HEALTH_URL:-}"
  if [[ -z "$base" ]] && [[ -f .env ]]; then
    base="$(grep -E '^APP_URL=' .env | head -1 | cut -d= -f2- | tr -d '\r' | sed 's/^"\(.*\)"$/\1/')"
  fi
  if [[ -z "$base" ]]; then
    log "No DEPLOY_HEALTH_URL or APP_URL; skip HTTP health verify"
    return 0
  fi
  local url="${base%/}/api/health"
  log "HTTP verify: GET $url"
  if curl -sfS --max-time 20 "$url" | grep -q '"status"'; then
    log "HTTP health OK"
    return 0
  fi
  err "HTTP health check failed (expected JSON with status from $url)"
  return 1
}

graceful_queue_restart() {
  log "php artisan queue:restart (workers finish current job)..."
  php artisan queue:restart 2>/dev/null || true
  sleep 2
  if command -v supervisorctl &>/dev/null; then
    if supervisorctl status 2>/dev/null | grep -q laravel-worker; then
      log "supervisorctl restart laravel-worker:* ..."
      supervisorctl restart laravel-worker:* 2>/dev/null || true
    else
      log "No laravel-worker in supervisor; queue:restart only"
    fi
  else
    log "Supervisor not found; ensure queue workers run"
  fi
}

log "--- Legacy deploy started ---"

if [[ "${BACKUP_GATE_ALREADY_RAN:-0}" != "1" ]]; then
  log "Running mandatory backup gate before legacy deploy..."
  bash "$REPO_ROOT/deployment/scripts/backup-gate.sh" || { err "backup-gate failed — deployment aborted"; exit 1; }
fi
export MARKER="$DEPLOY_PATH/backups/.last-gate-success.json"
export BACKUP_ROOT="$DEPLOY_PATH/backups"
export EXPECTED_SHA="$(git rev-parse HEAD 2>/dev/null || echo '')"
bash "$REPO_ROOT/deployment/scripts/backup-gate-verify.sh" || { err "backup-gate verification failed — deployment aborted"; exit 1; }

log "git fetch + reset to origin/main..."
git fetch origin main
git reset --hard origin/main
if [[ "${DEPLOY_GIT_CLEAN:-0}" == "1" ]]; then
  log "git clean -fd (DEPLOY_GIT_CLEAN=1) — removes untracked files under app tree"
  git clean -fd
fi

log "composer install..."
export COMPOSER_ALLOW_SUPERUSER=1
composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev

log "Backup gate already captured DB snapshot — skipping duplicate pre-migrate backup"
if [[ "${BACKUP_GATE_LEGACY_DB:-0}" == "1" ]]; then
  log "deploy:backup-database (legacy duplicate)..."
  php artisan deploy:backup-database --no-interaction || { err "deploy:backup-database failed"; exit 1; }
fi

log "npm ci..."
npm ci

log "npm run build..."
export VITE_USE_BUILD="${VITE_USE_BUILD:-true}"
export VITE_APP_NAME="${VITE_APP_NAME:-Default Company}"
npm run build

log "artisan migrate..."
php artisan migrate --force --no-interaction

log "artisan permissions:sync..."
php artisan permissions:sync --no-interaction

log "artisan tenants:update..."
php artisan tenants:update --no-interaction || log "!! some tenants were not updated (listed above); fix, then rerun: php artisan tenants:update"

log "artisan optimize..."
if [[ -f .rootk/tenant.env || -f .rootk/branding.json ]]; then
  log "ROOTK managed tenant detected — keeping config uncached for live branding"
  php artisan config:clear
else
  php artisan config:cache
fi
php artisan route:cache
php artisan view:cache
php artisan event:cache 2>/dev/null || true

log "deploy:record-info..."
php artisan deploy:record-info --sha="$(git rev-parse HEAD)" --no-interaction

chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
chmod -R 775 storage bootstrap/cache 2>/dev/null || true

graceful_queue_restart
reload_php_fpm
reload_nginx

if php artisan production:verify --strict-drivers 2>/dev/null; then
  log "production:verify OK"
else
  err "production:verify failed (check .env: CACHE_STORE, SESSION_DRIVER, QUEUE_CONNECTION)"
fi

if [[ "${DEPLOY_STRICT_HEALTH:-0}" == "1" ]]; then
  verify_deploy_health || exit 1
else
  verify_deploy_health || log "HTTP health verify failed (non-fatal; set DEPLOY_STRICT_HEALTH=1 to fail deploy)"
fi

log "--- Legacy deploy finished ---"
