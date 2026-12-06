#!/usr/bin/env bash
set -euo pipefail
export BASE_URL="${BASE_URL:-https://dar-elkhebra.rootk-eg.com}"
export API_TOKEN="$(tr -d '\n\r' < /tmp/api-token.txt)"
if [[ -z "${API_TOKEN}" ]]; then
  echo "Missing /tmp/api-token.txt — run /tmp/vps-prod-smoke.sh first"
  exit 1
fi
exec k6 run /var/www/dar-elkhebra/deployment/k6/prod-api-authed.js
