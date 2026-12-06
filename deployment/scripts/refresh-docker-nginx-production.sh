#!/usr/bin/env bash
# Refresh ROOTK Docker nginx for production after atomic deploy or routing cutover.
#
# Problem: bind-mounting a concrete releases/<sha>/public freezes that inode inside
# the nginx container. After the next atomic deploy, static assets can stay stale
# while PHP-FPM already runs the new release.
#
# Fix: mount the deploy root (`/var/www/dar-elkhebra`) so nginx follows the live
# `current` symlink on every request. Still update PHP-FPM `chdir` to the new release.
#
# Usage:
#   DEPLOY_ROOT=/var/www/dar-elkhebra \
#   RELEASE_DIR=/var/www/dar-elkhebra/releases/<sha> \
#   bash deployment/scripts/refresh-docker-nginx-production.sh
#
# Env:
#   DEPLOY_ROOT              — production deploy root (required)
#   RELEASE_DIR              — full path to active release (required)
#   SKIP_DOCKER_NGINX_REFRESH=1 — bypass (emergency only)
set -euo pipefail

DEPLOY_ROOT="${DEPLOY_ROOT:-${DEPLOY_PATH:-}}"
RELEASE_DIR="${RELEASE_DIR:-}"
COMPOSE_DIR="${DOCKER_COMPOSE_DIR:-/opt/rootk/apps/ROOTK_SYSTEM/deployments/production}"
COMPOSE_FILE="${COMPOSE_DIR}/docker-compose.yml"
ENV_FILE="${COMPOSE_ENV_FILE:-${COMPOSE_DIR}/.env.production}"
NGINX_CONF_DIR="${DOCKER_NGINX_CONF_DIR:-${COMPOSE_DIR}/nginx/conf.d}"
NGINX_CONTAINER="${DOCKER_NGINX_CONTAINER:-rootk-prod-nginx}"
PROD_HOST="${PROD_HOST:-dar-elkhebra.rootk-eg.com}"
CONTAINER_PUBLIC="${CONTAINER_PUBLIC_MOUNT:-/var/www/dar-elkhebra/current/public}"
FPM_POOL="/etc/php/8.4/fpm/pool.d/dar-elkhebra.conf"
FPM_RUN="/run/php-fpm-dar-elkhebra"

log() { echo "[$(date -Iseconds)] [docker-nginx-prod-refresh] $*"; }
die() { echo "::error::[docker-nginx-prod-refresh] $*" >&2; exit 1; }

[[ "${SKIP_DOCKER_NGINX_REFRESH:-0}" == "1" ]] && { log "SKIP_DOCKER_NGINX_REFRESH=1 — skipped"; exit 0; }
[[ -n "$DEPLOY_ROOT" ]] || die "DEPLOY_ROOT required"
[[ -n "$RELEASE_DIR" ]] || die "RELEASE_DIR required"
[[ -d "$RELEASE_DIR/public" ]] || die "Release public missing: $RELEASE_DIR/public"
[[ -f "$COMPOSE_FILE" ]] || { log "No docker-compose at $COMPOSE_FILE — skip (non-Docker edge)"; exit 0; }
command -v docker >/dev/null 2>&1 || { log "docker not installed — skip"; exit 0; }

RELEASE_PUBLIC="$(readlink -f "$RELEASE_DIR/public")"
RELEASE_ROOT="$(dirname "$RELEASE_PUBLIC")"
DEPLOY_ROOT_RESOLVED="$(readlink -f "$DEPLOY_ROOT")"
log "Production docker nginx refresh — release=$RELEASE_ROOT deploy_root=$DEPLOY_ROOT_RESOLVED"

# --- PHP-FPM pool: point chdir at resolved release (not symlink) ---
if [[ -f "$FPM_POOL" ]]; then
  if grep -q '^chdir = ' "$FPM_POOL"; then
    sed -i "s|^chdir = .*|chdir = ${RELEASE_ROOT}|" "$FPM_POOL"
  else
    sed -i "/^\[dar-elkhebra\]/a chdir = ${RELEASE_ROOT}" "$FPM_POOL"
  fi
  if systemctl is-active --quiet php8.4-fpm 2>/dev/null; then
    systemctl reload php8.4-fpm 2>/dev/null || systemctl restart php8.4-fpm
  fi
  [[ -S "${FPM_RUN}/dar-elkhebra.sock" ]] || die "FPM production socket missing after reload"
  log "PHP-FPM pool chdir → $RELEASE_ROOT"
fi

# --- public/storage link: uploads live in shared storage, outside the release ---
SHARED_PUBLIC="$(readlink -f "${DEPLOY_ROOT}/shared/storage/app/public" 2>/dev/null || true)"
if [[ -n "$SHARED_PUBLIC" ]]; then
  mkdir -p "$SHARED_PUBLIC"
  if [[ ! -e "${RELEASE_PUBLIC}/storage" ]]; then
    ln -s "$SHARED_PUBLIC" "${RELEASE_PUBLIC}/storage"
    chown -h www-data:www-data "${RELEASE_PUBLIC}/storage" 2>/dev/null || true
    log "created ${RELEASE_PUBLIC}/storage → $SHARED_PUBLIC"
  fi
fi

# --- docker-compose: mount deploy root so `current` symlink stays live ---
HOST_MOUNT="${DEPLOY_ROOT_RESOLVED}:${DEPLOY_ROOT_RESOLVED}:ro"
# Keep an explicit shared-storage mount so public/storage (symlink into shared/)
# remains resolvable even if a future compose layout drops the parent mount.
STORAGE_MOUNT=""
[[ -n "$SHARED_PUBLIC" && -d "$SHARED_PUBLIC" ]] && STORAGE_MOUNT="${SHARED_PUBLIC}:${SHARED_PUBLIC}:ro"
# Remove legacy flat/public/release mounts and prior parent mounts (preserve staging)
sed -i "\|/var/www/dar-elkhebra/public:/var/www/dar-elkhebra/public|d" "$COMPOSE_FILE"
sed -i "\|/var/www/dar-elkhebra/releases/.*public:/var/www/dar-elkhebra/current/public|d" "$COMPOSE_FILE"
sed -i "\|/var/www/dar-elkhebra:/var/www/dar-elkhebra:ro|d" "$COMPOSE_FILE"
[[ -n "$STORAGE_MOUNT" ]] && sed -i "\|^      - ${SHARED_PUBLIC}:${SHARED_PUBLIC}:ro$|d" "$COMPOSE_FILE"
if grep -q "php-fpm-dar-elkhebra:/run/php-fpm-dar-elkhebra" "$COMPOSE_FILE"; then
  sed -i "\|php-fpm-dar-elkhebra:/run/php-fpm-dar-elkhebra|a\\      - ${HOST_MOUNT}" "$COMPOSE_FILE"
  [[ -n "$STORAGE_MOUNT" ]] && sed -i "\|php-fpm-dar-elkhebra:/run/php-fpm-dar-elkhebra|a\\      - ${STORAGE_MOUNT}" "$COMPOSE_FILE"
else
  die "Cannot locate php-fpm-dar-elkhebra insert point in $COMPOSE_FILE"
fi
log "docker-compose mount → $HOST_MOUNT${STORAGE_MOUNT:+ , $STORAGE_MOUNT}"

# --- Nginx vhost: root must match container mount path ---
for conf in "${NGINX_CONF_DIR}/dar-elkhebra.rootk-eg.com.conf" \
            "${NGINX_CONF_DIR}/dar-elkhebra.rootk-eg.com.443.conf"; do
  [[ -f "$conf" ]] || continue
  sed -i 's|root /var/www/dar-elkhebra/public;|root /var/www/dar-elkhebra/current/public;|g' "$conf"
  log "nginx vhost root → current/public ($conf)"
done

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

docker exec "$NGINX_CONTAINER" test -f "${CONTAINER_PUBLIC}/index.php" \
  || die "index.php not visible in container at ${CONTAINER_PUBLIC}"

if [[ -n "$SHARED_PUBLIC" ]]; then
  docker exec "$NGINX_CONTAINER" test -d "${CONTAINER_PUBLIC}/storage" \
    || die "public/storage not resolvable in container — uploaded files would return 404"
  log "public/storage resolvable in container"
fi

HEALTH="$(docker exec "$NGINX_CONTAINER" curl -skS -H "Host: ${PROD_HOST}" \
  "https://127.0.0.1/api/health" 2>/dev/null || true)"
echo "$HEALTH" | grep -q '"status"' \
  || die "Production health check failed after nginx refresh (response: ${HEALTH:0:200})"

log "Docker nginx production refresh PASSED — routing healthy"
echo "__DOCKER_NGINX_PROD_REFRESH_PASSED__=1"
echo "__DOCKER_NGINX_MOUNT__=${HOST_MOUNT}"
