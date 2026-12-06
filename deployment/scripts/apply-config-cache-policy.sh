#!/usr/bin/env bash
# Keep managed ROOTK tenant branding live; cache config only for unmanaged deployments.
set -euo pipefail
if [[ -f .rootk/tenant.env || -f .rootk/branding.json ]]; then
  echo "[config-policy] ROOTK managed tenant — config:clear"
  php artisan config:clear
else
  echo "[config-policy] Unmanaged deployment — config:cache"
  php artisan config:cache
fi
