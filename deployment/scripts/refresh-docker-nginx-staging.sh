#!/usr/bin/env bash
# Refresh ROOTK Docker nginx bind-mount after atomic staging deploy.
#
# Problem: bind-mounting a concrete releases/<sha>/public freezes that inode inside
# the nginx container. After the next atomic deploy, static assets can stay stale.
#
# Fix: mount the staging deploy root so nginx follows the live `current` symlink.
# Still update PHP-FPM `chdir` to the new release.
#
# Usage (auto-invoked from deploy-atomic.sh for staging):
#   DEPLOY_ROOT=/var/www/dar-elkhebra-staging \
#   RELEASE_DIR=/var/www/dar-elkhebra-staging/releases/<sha> \
#   bash deployment/scripts/refresh-docker-nginx-staging.sh
#
# Env:
#   DEPLOY_ROOT      — staging deploy root (required)
#   RELEASE_DIR      — full path to active release (required)
#   SKIP_DOCKER_NGINX_REFRESH=1 — bypass (emergency only)
set -euo pipefail

DEPLOY_ROOT="${DEPLOY_ROOT:-${DEPLOY_PATH:-}}"
RELEASE_DIR="${RELEASE_DIR:-}"
COMPOSE_DIR="${DOCKER_COMPOSE_DIR:-/opt/rootk/apps/ROOTK_SYSTEM/deployments/production}"
COMPOSE_FILE="${COMPOSE_DIR}/docker-compose.yml"
ENV_FILE="${COMPOSE_ENV_FILE:-${COMPOSE_DIR}/.env.production}"
NGINX_CONTAINER="${DOCKER_NGINX_CONTAINER:-rootk-prod-nginx}"
STAGING_HOST="${STAGING_HOST:-staging.dar-elkhebra.rootk-eg.com}"
CONTAINER_PUBLIC="${CONTAINER_PUBLIC_MOUNT:-/var/www/dar-elkhebra-staging/current/public}"
FPM_POOL="/etc/php/8.4/fpm/pool.d/dar-elkhebra-staging.conf"
FPM_RUN="/run/php-fpm-dar-elkhebra-staging"

log() { echo "[$(date -Iseconds)] [docker-nginx-refresh] $*"; }
die() { echo "::error::[docker-nginx-refresh] $*" >&2; exit 1; }

[[ "${SKIP_DOCKER_NGINX_REFRESH:-0}" == "1" ]] && { log "SKIP_DOCKER_NGINX_REFRESH=1 — skipped"; exit 0; }
[[ -n "$DEPLOY_ROOT" ]] || die "DEPLOY_ROOT required"
[[ -n "$RELEASE_DIR" ]] || die "RELEASE_DIR required"
[[ -d "$RELEASE_DIR/public" ]] || die "Release public missing: $RELEASE_DIR/public"
[[ -f "$COMPOSE_FILE" ]] || { log "No docker-compose at $COMPOSE_FILE — skip (non-Docker edge)"; exit 0; }
command -v docker >/dev/null 2>&1 || { log "docker not installed — skip"; exit 0; }

RELEASE_PUBLIC="$(readlink -f "$RELEASE_DIR/public")"
RELEASE_ROOT="$(dirname "$RELEASE_PUBLIC")"
DEPLOY_ROOT_RESOLVED="$(readlink -f "$DEPLOY_ROOT")"
log "Staging docker nginx refresh — release=$RELEASE_ROOT deploy_root=$DEPLOY_ROOT_RESOLVED"

# --- PHP-FPM pool: point chdir at resolved release (not symlink) ---
if [[ -f "$FPM_POOL" ]]; then
  sed -i "s|^chdir = .*|chdir = ${RELEASE_ROOT}|" "$FPM_POOL"
  if systemctl is-active --quiet php8.4-fpm 2>/dev/null; then
    systemctl reload php8.4-fpm 2>/dev/null || systemctl restart php8.4-fpm
  fi
  [[ -S "${FPM_RUN}/staging.sock" ]] || die "FPM staging socket missing after reload"
  log "PHP-FPM pool chdir → $RELEASE_ROOT"
fi

# --- docker-compose: mount staging root so `current` symlink stays live ---
HOST_MOUNT="${DEPLOY_ROOT_RESOLVED}:${DEPLOY_ROOT_RESOLVED}:ro"
if grep -q "dar-elkhebra-staging" "$COMPOSE_FILE"; then
  # Drop legacy release/public mounts and prior parent mounts
  sed -i "\|dar-elkhebra-staging/releases/.*public:|d" "$COMPOSE_FILE"
  sed -i "\|/var/www/dar-elkhebra-staging:/var/www/dar-elkhebra-staging:ro|d" "$COMPOSE_FILE"
  if grep -q "php-fpm-dar-elkhebra-staging" "$COMPOSE_FILE"; then
    sed -i "\|php-fpm-dar-elkhebra-staging|a\\      - ${HOST_MOUNT}" "$COMPOSE_FILE"
  elif grep -q "php-fpm-dar-elkhebra" "$COMPOSE_FILE"; then
    sed -i "\|php-fpm-dar-elkhebra:/run/php-fpm-dar-elkhebra|a\\      - ${HOST_MOUNT}" "$COMPOSE_FILE"
  else
    die "Cannot locate insert point in $COMPOSE_FILE"
  fi
  log "docker-compose mount → $HOST_MOUNT"
else
  log "No staging volume in compose — appending"
  sed -i "/services:/,/nginx:/{
    /nginx:/a\\
      - ${HOST_MOUNT}
  }" "$COMPOSE_FILE" 2>/dev/null || die "Failed to patch docker-compose.yml"
fi

# --- Recreate nginx only (do not touch api/web/redis/postgres) ---
cd "$COMPOSE_DIR"
if [[ -f "$ENV_FILE" ]]; then
  docker compose --env-file "$ENV_FILE" up -d nginx --force-recreate --no-deps
else
  docker compose up -d nginx --force-recreate --no-deps
fi

sleep 3
docker exec "$NGINX_CONTAINER" nginx -t
docker exec "$NGINX_CONTAINER" nginx -s reload 2>/dev/null || true

# --- Verify routing inside container ---
docker exec "$NGINX_CONTAINER" test -f "${CONTAINER_PUBLIC}/index.php" \
  || die "index.php not visible in container at ${CONTAINER_PUBLIC}"

HEALTH="$(docker exec "$NGINX_CONTAINER" curl -skS -H "Host: ${STAGING_HOST}" \
  "https://127.0.0.1/api/health" 2>/dev/null || true)"
echo "$HEALTH" | grep -q '"status"' \
  || die "Staging health check failed after nginx refresh"

PING="$(docker exec "$NGINX_CONTAINER" curl -skS -H "Host: ${STAGING_HOST}" \
  "https://127.0.0.1/nginx-health" 2>/dev/null || true)"
echo "$PING" | grep -q 'pong-staging' \
  || die "Staging nginx-health failed after refresh"

log "Docker nginx refresh PASSED — routing healthy"
echo "__DOCKER_NGINX_REFRESH_PASSED__=1"
echo "__DOCKER_NGINX_MOUNT__=${HOST_MOUNT}"
