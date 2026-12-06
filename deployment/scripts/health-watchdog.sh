#!/usr/bin/env bash
# Cron-friendly probe: curl public /api/health; on failure run self-heal-lite (same user as PHP).
# Crontab example (every minute):
#   * * * * * DEPLOY_PATH=/var/www/dar-elkhebra HEALTH_URL=https://example.com/api/health /var/www/dar-elkhebra/deployment/scripts/health-watchdog.sh
set -euo pipefail
DEPLOY_PATH="${DEPLOY_PATH:-/var/www/dar-elkhebra}"
HEALTH_URL="${HEALTH_URL:-}"
if [[ -z "$HEALTH_URL" ]]; then
  echo "HEALTH_URL required (full URL to /api/health)" >&2
  exit 2
fi
if curl -sfS --max-time 20 "$HEALTH_URL" | grep -q '"status"[[:space:]]*:[[:space:]]*"ok"'; then
  exit 0
fi
echo "$(date -Iseconds) health-watchdog: probe failed for $HEALTH_URL" >&2
exec "$DEPLOY_PATH/deployment/scripts/self-heal-lite.sh"
