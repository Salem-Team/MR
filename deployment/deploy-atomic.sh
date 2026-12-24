#!/usr/bin/env bash
# =============================================================================
# Atomic Capistrano-style deploy: releases/<sha>, shared/.env + storage, current
# Invoked from repo root deploy.sh when DEPLOY_ATOMIC!=0
# Env (set by CI or shell):
#   DEPLOY_ROOT      — app root (default DEPLOY_PATH), contains .git, releases/, shared/, current
#   RELEASE_SHA      — full git commit (default: origin/main after fetch)
#   BUILD_ARCHIVE    — optional .tgz of public/build (from CI) → extracted to public/build
#   DEPLOY_STRICT_HEALTH, DEPLOY_GIT_CLEAN (clean untracked only in legacy; ignored here)
# =============================================================================
set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEPLOY_ROOT="${DEPLOY_ROOT:-${DEPLOY_PATH:-$REPO_ROOT}}"
export DEPLOY_PATH="$DEPLOY_ROOT"

LOG_FILE="${DEPLOY_LOG:-$DEPLOY_ROOT/shared/storage/logs/deploy.log}"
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

refresh_docker_nginx_edge() {
  local script=""
  case "$DEPLOY_ROOT" in
    *dar-elkhebra-staging*)
      script="$REPO_ROOT/deployment/scripts/refresh-docker-nginx-staging.sh"
      log "Staging deploy detected — refreshing Docker nginx bind-mount..."
      ;;
    /var/www/dar-elkhebra|*/dar-elkhebra)
      script="$REPO_ROOT/deployment/scripts/refresh-docker-nginx-production.sh"
      log "Production deploy detected — refreshing Docker nginx bind-mount..."
      ;;
    *)
      log "No Docker nginx refresh for DEPLOY_ROOT=$DEPLOY_ROOT — skip"
      return 0
      ;;
  esac
  [[ -f "$script" ]] || { log "docker nginx refresh script missing — skip"; return 0; }
  DEPLOY_ROOT="$DEPLOY_ROOT" RELEASE_DIR="$RELEASE_DIR" bash "$script" \
    || { err "Docker nginx refresh failed — routing may be broken"; return 1; }
}

verify_deploy_health() {
  if ! command -v curl &>/dev/null; then
    log "curl missing; skip HTTP health verify"
    return 0
  fi
  local base="${DEPLOY_HEALTH_URL:-}"
  if [[ -z "$base" ]] && [[ -f "$DEPLOY_ROOT/shared/.env" ]]; then
    base="$(grep -E '^APP_URL=' "$DEPLOY_ROOT/shared/.env" | head -1 | cut -d= -f2- | tr -d '\r' | sed 's/^"\(.*\)"$/\1/')"
  fi
  if [[ -z "$base" ]] && [[ -f "$DEPLOY_ROOT/current/.env" ]]; then
    base="$(grep -E '^APP_URL=' "$DEPLOY_ROOT/current/.env" | head -1 | cut -d= -f2- | tr -d '\r' | sed 's/^"\(.*\)"$/\1/')"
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

sync_production_queue_supervisor() {
  local sync_script="$REPO_ROOT/deployment/scripts/sync-production-queue-supervisor.sh"
  [[ -f "$sync_script" ]] || { log "Queue supervisor sync script missing — skip"; return 0; }
  case "$DEPLOY_ROOT" in
    /var/www/dar-elkhebra|*/dar-elkhebra)
      log "Sync production supervisor queue config (atomic current/artisan)..."
      DEPLOY_ROOT="$DEPLOY_ROOT" bash "$sync_script" || log "Supervisor sync failed (non-fatal)"
      ;;
    *)
      log "No queue supervisor sync for DEPLOY_ROOT=$DEPLOY_ROOT"
      ;;
  esac
}

graceful_queue_restart() {
  local d="${DEPLOY_ROOT}/current"
  [[ -d "$d" ]] || d="$RELEASE_DIR"
  sync_production_queue_supervisor
  log "php artisan queue:restart (cwd $d)..."
  (cd "$d" && php artisan queue:restart 2>/dev/null) || true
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

bootstrap_shared_layout() {
  mkdir -p "$DEPLOY_ROOT/shared/storage/logs"
  mkdir -p "$DEPLOY_ROOT/shared/storage/framework/"{sessions,views,cache,cache/data}
  mkdir -p "$DEPLOY_ROOT/shared/storage/app/public"
  mkdir -p "$DEPLOY_ROOT/shared/storage/app/backups"
  mkdir -p "$DEPLOY_ROOT/shared/.rootk"
  mkdir -p "$DEPLOY_ROOT/shared/branding-public"
  mkdir -p "$DEPLOY_ROOT/releases"
  mkdir -p "$DEPLOY_ROOT/backups"/{db,private,config}

  if [[ ! -f "$DEPLOY_ROOT/shared/.env" ]]; then
    if [[ -f "$DEPLOY_ROOT/.env" ]]; then
      log "Bootstrap: copy .env → shared/.env"
      cp -a "$DEPLOY_ROOT/.env" "$DEPLOY_ROOT/shared/.env"
    else
      err "No shared/.env and no $DEPLOY_ROOT/.env — create shared/.env on the server"
      exit 1
    fi
  fi

  if [[ ! -f "$DEPLOY_ROOT/shared/storage/.bootstrapped" ]]; then
    if [[ -d "$DEPLOY_ROOT/storage" ]] && [[ -n "$(ls -A "$DEPLOY_ROOT/storage" 2>/dev/null)" ]]; then
      log "Bootstrap: rsync legacy storage → shared/storage"
      rsync -a "$DEPLOY_ROOT/storage/" "$DEPLOY_ROOT/shared/storage/" || true
    fi
    touch "$DEPLOY_ROOT/shared/storage/.bootstrapped"
  fi
}

prune_old_releases() {
  local keep="${DEPLOY_RELEASE_KEEP:-8}"
  local idx=0
  while IFS= read -r dir; do
    [[ -z "$dir" ]] && continue
    idx=$((idx + 1))
    if [[ "$idx" -gt "$keep" ]]; then
      log "Prune old release: $dir"
      rm -rf "$dir"
    fi
  done < <(find "$DEPLOY_ROOT/releases" -mindepth 1 -maxdepth 1 -type d -printf '%T@\t%p\n' 2>/dev/null | sort -nr | cut -f2-)
}

# --- main ---
log "--- Atomic deploy started (DEPLOY_ROOT=$DEPLOY_ROOT) ---"

cd "$DEPLOY_ROOT" || { err "DEPLOY_ROOT missing: $DEPLOY_ROOT"; exit 1; }
[[ -d "$DEPLOY_ROOT/.git" ]] || { err "No .git at $DEPLOY_ROOT — atomic deploy needs git clone at deploy root"; exit 1; }

bootstrap_shared_layout

DEPLOY_GIT_REF="${DEPLOY_GIT_REF:-main}"
log "git fetch origin ${DEPLOY_GIT_REF}..."
git fetch origin "${DEPLOY_GIT_REF}"

TARGET_SHA="${RELEASE_SHA:-$(git rev-parse "origin/${DEPLOY_GIT_REF}")}"
readonly TARGET_SHA
export RELEASE_SHA="$TARGET_SHA"

# --- Mandatory backup gate (ABORT on failure) ---
if [[ "${BACKUP_GATE_ALREADY_RAN:-0}" != "1" ]]; then
  log "Running mandatory backup gate before deploy..."
  bash "$REPO_ROOT/deployment/scripts/backup-gate.sh" || { err "backup-gate failed — deployment aborted"; exit 1; }
else
  log "Backup gate already ran in CI — verifying marker..."
fi
export MARKER="$DEPLOY_ROOT/backups/.last-gate-success.json"
export BACKUP_ROOT="$DEPLOY_ROOT/backups"
export EXPECTED_SHA="$TARGET_SHA"
bash "$REPO_ROOT/deployment/scripts/backup-gate-verify.sh" || { err "backup-gate verification failed — deployment aborted"; exit 1; }

RELEASE_DIR="$DEPLOY_ROOT/releases/$TARGET_SHA"

if [[ -d "$RELEASE_DIR" ]]; then
  log "Removing incomplete/stale release dir $RELEASE_DIR"
  rm -rf "$RELEASE_DIR"
fi

mkdir -p "$RELEASE_DIR"
log "git archive $TARGET_SHA → $RELEASE_DIR"
git archive --format=tar "$TARGET_SHA" | tar -x -C "$RELEASE_DIR"

# Required before composer post-autoload (package:discover writes bootstrap/cache)
mkdir -p "$RELEASE_DIR/bootstrap/cache"

cd "$RELEASE_DIR"
ln -sfn "$DEPLOY_ROOT/shared/.env" .env
rm -rf storage
ln -sfn "$DEPLOY_ROOT/shared/storage" storage

# Persist ROOTK tenant branding across atomic releases (tenant.env / branding.json).
if [[ -d "$DEPLOY_ROOT/shared/.rootk" ]] && [[ -n "$(ls -A "$DEPLOY_ROOT/shared/.rootk" 2>/dev/null)" ]]; then
  rm -rf .rootk
  ln -sfn "$DEPLOY_ROOT/shared/.rootk" .rootk
  log "Linked shared/.rootk → release .rootk"
fi
if [[ -d "$DEPLOY_ROOT/shared/branding-public" ]] && [[ -n "$(ls -A "$DEPLOY_ROOT/shared/branding-public" 2>/dev/null)" ]]; then
  mkdir -p public/branding
  cp -a "$DEPLOY_ROOT/shared/branding-public/." public/branding/
  log "Restored shared branding assets → public/branding"
fi

log "composer install..."
export COMPOSER_ALLOW_SUPERUSER=1
composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev

if [[ -n "${BUILD_ARCHIVE:-}" ]] && [[ -f "$BUILD_ARCHIVE" ]]; then
  log "Extract frontend from BUILD_ARCHIVE=$BUILD_ARCHIVE → public/build"
  mkdir -p public
  tar -xzf "$BUILD_ARCHIVE" -C public
  rm -f "$BUILD_ARCHIVE" || true
else
  log "npm ci && npm run build (no BUILD_ARCHIVE)"
  export VITE_USE_BUILD="${VITE_USE_BUILD:-true}"
  export VITE_APP_NAME="${VITE_APP_NAME:-Default Company}"
  npm ci
  npm run build
fi

log "Backup gate already captured DB snapshot — skipping duplicate pre-migrate backup"
# Legacy path kept for non-gate deploys only (BACKUP_GATE_ALREADY_RAN=0 runs gate above).
if [[ "${BACKUP_GATE_ALREADY_RAN:-0}" == "1" && "${BACKUP_GATE_LEGACY_DB:-0}" == "1" ]]; then
  log "deploy:backup-database (legacy duplicate)..."
  php artisan deploy:backup-database --no-interaction || { err "deploy:backup-database failed"; exit 1; }
fi

log "artisan migrate..."
php artisan migrate --force --no-interaction

log "artisan permissions:sync..."
php artisan permissions:sync --no-interaction

log "artisan tenants:update..."
php artisan tenants:update --no-interaction || log "!! some tenants were not updated (listed above); fix, then rerun: php artisan tenants:update"

log "artisan optimize:clear (release-scoped)..."
php artisan optimize:clear

log "artisan optimize (live ROOTK config + route/view cache)..."
if [[ -f .rootk/tenant.env || -f .rootk/branding.json ]]; then
  log "ROOTK managed tenant detected — keeping config uncached for live branding"
  php artisan config:clear
else
  php artisan config:cache
fi
php artisan route:cache
php artisan view:cache
php artisan event:cache 2>/dev/null || true

log "Validate release caches before symlink activation..."
bash "$REPO_ROOT/deployment/scripts/validate-release-cache.sh" "$RELEASE_DIR" \
  || { err "Release cache validation failed — leaving current symlink unchanged"; exit 1; }

php artisan deploy:record-info --sha="$TARGET_SHA" --no-interaction

chown -R www-data:www-data "$DEPLOY_ROOT/shared/storage" "$RELEASE_DIR/bootstrap/cache" 2>/dev/null || true
chmod -R 775 "$DEPLOY_ROOT/shared/storage" "$RELEASE_DIR/bootstrap/cache" 2>/dev/null || true

if ! php artisan production:verify --strict-drivers 2>/dev/null; then
  err "production:verify failed — leaving current symlink unchanged"
  exit 1
fi

log "Activate release: current → $TARGET_SHA"
ln -sfn "$RELEASE_DIR" "$DEPLOY_ROOT/current"

prune_old_releases

graceful_queue_restart
reload_php_fpm
reload_nginx
if [[ "${SKIP_DOCKER_NGINX_REFRESH:-0}" == "1" ]]; then
  log "SKIP_DOCKER_NGINX_REFRESH=1 — edge refresh skipped"
elif ! refresh_docker_nginx_edge; then
  if [[ "${DEPLOY_STRICT_DOCKER_NGINX:-1}" == "1" ]]; then
    err "Docker nginx refresh failed — aborting deploy (set DEPLOY_STRICT_DOCKER_NGINX=0 to override)"
    exit 1
  fi
  log "Docker nginx refresh failed (non-fatal — DEPLOY_STRICT_DOCKER_NGINX=0)"
fi

if [[ "${DEPLOY_STRICT_HEALTH:-0}" == "1" ]]; then
  verify_deploy_health || exit 1
else
  verify_deploy_health || log "HTTP health verify failed (non-fatal)"
fi

log "--- Atomic deploy finished ---"
