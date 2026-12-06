#!/usr/bin/env bash
# Verify config:cache and route:cache artifacts in an atomic release directory.
# Usage:
#   bash deployment/scripts/validate-release-cache.sh /var/www/dar-elkhebra/releases/<sha>
#   RELEASE_DIR=/path/to/release bash deployment/scripts/validate-release-cache.sh
set -euo pipefail

RELEASE_DIR="${1:-${RELEASE_DIR:-}}"
die() { echo "::error::[validate-release-cache] $*" >&2; exit 1; }
log() { echo "[$(date -Iseconds)] [validate-release-cache] $*"; }

[[ -n "$RELEASE_DIR" ]] || die "RELEASE_DIR required (arg or env)"
[[ -d "$RELEASE_DIR" ]] || die "Release directory missing: $RELEASE_DIR"
[[ -L "$RELEASE_DIR/.env" || -f "$RELEASE_DIR/.env" ]] || die ".env not linked in release: $RELEASE_DIR"

CONFIG="$RELEASE_DIR/bootstrap/cache/config.php"
ROUTES=( "$RELEASE_DIR"/bootstrap/cache/routes-*.php )

ROOTK_MANAGED=0
if [[ -f "$RELEASE_DIR/.rootk/tenant.env" || -f "$RELEASE_DIR/.rootk/branding.json" ]]; then
  ROOTK_MANAGED=1
fi
if [[ "$ROOTK_MANAGED" -eq 1 ]]; then
  [[ ! -f "$CONFIG" ]] || die "managed ROOTK release must not ship stale config cache — remove $CONFIG"
else
  [[ -f "$CONFIG" ]] || die "config:cache missing — $CONFIG not found"
  [[ -s "$CONFIG" ]] || die "config:cache empty — $CONFIG has zero bytes"
fi

if [[ ! -e "${ROUTES[0]:-}" ]]; then
  die "route:cache missing — no routes-*.php in $RELEASE_DIR/bootstrap/cache"
fi

for route_file in "${ROUTES[@]}"; do
  [[ -s "$route_file" ]] || die "route:cache empty — $route_file has zero bytes"
done

log "File checks passed: config policy + ${#ROUTES[@]} route cache file(s)"

cd "$RELEASE_DIR"
if php artisan deploy:verify --skip-http >/dev/null 2>&1; then
  log "deploy:verify passed (config policy + route cache)"
else
  php artisan deploy:verify --skip-http || die "deploy:verify failed"
fi

if php artisan production:verify --strict-drivers --skip-sidebar-http >/dev/null 2>&1; then
  log "production:verify passed"
else
  php artisan production:verify --strict-drivers --skip-sidebar-http \
    || die "production:verify failed — fix release before activating symlink"
fi

log "Release cache validation PASSED"
echo "__RELEASE_CACHE_VALIDATION_PASSED__=1"
echo "__CONFIG_CACHE_POLICY__=$([[ "$ROOTK_MANAGED" -eq 1 ]] && echo live || echo cached)"
echo "__ROUTE_CACHE__=${ROUTES[0]}"
