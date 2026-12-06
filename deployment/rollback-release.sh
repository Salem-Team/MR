#!/usr/bin/env bash
# Point current symlink to a previous release directory under releases/.
# Usage: sudo -u deploy DEPLOY_ROOT=/var/www/dar-elkhebra ./deployment/rollback-release.sh [COMMIT_SHA]
# If SHA omitted, lists recent releases and exits 1.
set -euo pipefail
DEPLOY_ROOT="${DEPLOY_ROOT:-${DEPLOY_PATH:-/var/www/dar-elkhebra}}"
TARGET="${1:-}"

if [[ ! -d "$DEPLOY_ROOT/releases" ]]; then
  echo "No releases/ under $DEPLOY_ROOT — not using atomic deploy"
  exit 1
fi

if [[ -z "$TARGET" ]]; then
  echo "Available releases (newest first):"
  ls -1t "$DEPLOY_ROOT/releases"
  echo "Usage: $0 <full_commit_sha>"
  exit 1
fi

REL="$DEPLOY_ROOT/releases/$TARGET"
if [[ ! -d "$REL" ]]; then
  echo "Release not found: $REL"
  exit 1
fi

ln -sfn "$REL" "$DEPLOY_ROOT/current"
echo "current -> $TARGET"

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
case "$DEPLOY_ROOT" in
  *dar-elkhebra-staging*)
    if [[ -f "$REPO_ROOT/deployment/scripts/refresh-docker-nginx-staging.sh" ]]; then
      DEPLOY_ROOT="$DEPLOY_ROOT" RELEASE_DIR="$REL" \
        bash "$REPO_ROOT/deployment/scripts/refresh-docker-nginx-staging.sh" || true
    fi
    ;;
  /var/www/dar-elkhebra|*/dar-elkhebra)
    if [[ -f "$REPO_ROOT/deployment/scripts/refresh-docker-nginx-production.sh" ]]; then
      DEPLOY_ROOT="$DEPLOY_ROOT" RELEASE_DIR="$REL" \
        bash "$REPO_ROOT/deployment/scripts/refresh-docker-nginx-production.sh" || true
    fi
    ;;
esac

if systemctl is-active --quiet php8.4-fpm 2>/dev/null; then systemctl reload php8.4-fpm; fi
if systemctl is-active --quiet php8.3-fpm 2>/dev/null; then systemctl reload php8.3-fpm; fi
if systemctl is-active --quiet php8.2-fpm 2>/dev/null; then systemctl reload php8.2-fpm; fi
nginx -t 2>/dev/null && systemctl reload nginx 2>/dev/null || true

(cd "$DEPLOY_ROOT/current" && php artisan queue:restart 2>/dev/null) || true

case "$DEPLOY_ROOT" in
  /var/www/dar-elkhebra|*/dar-elkhebra)
    if [[ -f "$REPO_ROOT/deployment/scripts/sync-production-queue-supervisor.sh" ]]; then
      DEPLOY_ROOT="$DEPLOY_ROOT" bash "$REPO_ROOT/deployment/scripts/sync-production-queue-supervisor.sh" --restart || true
    elif command -v supervisorctl &>/dev/null; then
      supervisorctl restart laravel-worker:* 2>/dev/null || true
    fi
    ;;
esac

echo "Rollback complete. Verify: curl -sS \${APP_URL}/api/health"
