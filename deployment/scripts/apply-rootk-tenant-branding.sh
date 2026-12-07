#!/usr/bin/env bash
# Apply ROOTK tenant branding keys to a local .env (manual / ops helper).
# Prefer ROOTK Dashboard sync in production — this script is for break-glass / local only.
#
# Usage:
#   DISPLAY_NAME="Acme" DISPLAY_NAME_AR="أكمي" DOMAIN="acme.example.com" \
#   EXPORT_PREFIX=ACME PRIMARY_COLOR="#1180ee" \
#   bash deployment/scripts/apply-rootk-tenant-branding.sh [.env]
set -euo pipefail

ENV_FILE="${1:-.env}"
[[ -f "$ENV_FILE" ]] || { echo "Missing $ENV_FILE"; exit 1; }

DISPLAY_NAME="${DISPLAY_NAME:-Default Company}"
DISPLAY_NAME_AR="${DISPLAY_NAME_AR:-الشركة الافتراضية}"
DOMAIN="${DOMAIN:-localhost}"
EXPORT_PREFIX="${EXPORT_PREFIX:-EXPORT}"
PRIMARY_COLOR="${PRIMARY_COLOR:-#1180ee}"
SECONDARY_COLOR="${SECONDARY_COLOR:-#0B2A6F}"
ACCENT_COLOR="${ACCENT_COLOR:-#4AA3DF}"
RELEASE_VERSION="${RELEASE_VERSION:-v1.6.11}"
LOGO_LIGHT="${LOGO_LIGHT:-/branding/default-logo.svg}"
LOGO_DARK="${LOGO_DARK:-/branding/default-logo.svg}"
FAVICON="${FAVICON:-/branding/default-favicon.svg}"

upsert() {
  local key="$1" val="$2"
  if grep -qE "^${key}=" "$ENV_FILE"; then
    if sed --version >/dev/null 2>&1; then
      sed -i -E "s|^${key}=.*|${key}=${val}|" "$ENV_FILE"
    else
      sed -i '' -E "s|^${key}=.*|${key}=${val}|" "$ENV_FILE"
    fi
  else
    printf '\n%s=%s\n' "$key" "$val" >> "$ENV_FILE"
  fi
}

upsert APP_NAME "\"${DISPLAY_NAME_AR}\""
upsert ROOTK_TENANT_DISPLAY_NAME "\"${DISPLAY_NAME}\""
upsert ROOTK_TENANT_DISPLAY_NAME_AR "\"${DISPLAY_NAME_AR}\""
upsert ROOTK_TENANT_DOMAIN "${DOMAIN}"
upsert ROOTK_RELEASE_VERSION "${RELEASE_VERSION}"
upsert BRAND_WEBSITE_TITLE "\"${DISPLAY_NAME_AR}\""
upsert BRAND_EXPORT_PREFIX "${EXPORT_PREFIX}"
upsert BRAND_PRIMARY_COLOR "${PRIMARY_COLOR}"
upsert BRAND_SECONDARY_COLOR "${SECONDARY_COLOR}"
upsert BRAND_ACCENT_COLOR "${ACCENT_COLOR}"
upsert BRAND_LOGO_LIGHT "${LOGO_LIGHT}"
upsert BRAND_LOGO_DARK "${LOGO_DARK}"
upsert BRAND_FAVICON "${FAVICON}"
upsert BRAND_MOBILE_APP_NAME "\"${DISPLAY_NAME_AR}\""

echo "Applied ROOTK tenant branding to $ENV_FILE (display=${DISPLAY_NAME})"

if command -v php >/dev/null 2>&1 && [[ -f artisan ]]; then
  php artisan config:clear >/dev/null 2>&1 || true
  php artisan view:clear >/dev/null 2>&1 || true
  php artisan route:clear >/dev/null 2>&1 || true
  echo "Cleared config/view/route caches (no config:cache — ROOTK managed tenants)."
fi
