#!/usr/bin/env bash
# VPS-native CI — equivalent of .github/workflows/ci.yml
# Usage: ./scripts/ci-run.sh [git-ref]
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/vps-cicd-common.sh
source "$SCRIPT_DIR/lib/vps-cicd-common.sh"

GIT_REF="${1:-HEAD}"
SHA="$(resolve_git_sha "$GIT_REF")"
LOG_FILE="$CICD_LOG_DIR/ci-run-${RUN_ID}.log"
exec > >(tee -a "$LOG_FILE") 2>&1

log "CI run started — ref=$GIT_REF sha=$SHA"
require_cmd php composer node npm git curl docker

cd "$REPO_ROOT"
git -C "$REPO_ROOT" checkout --detach "$SHA" 2>/dev/null || git -C "$REPO_ROOT" fetch origin && git -C "$REPO_ROOT" checkout --detach "$SHA"

# --- test job ---
run_step "PHPUnit + Laravel prepare" bash -c '
  cd "$REPO_ROOT"
  composer install --no-interaction --prefer-dist --optimize-autoloader
  prepare_laravel_ci_env
  php artisan openapi:export --only-api --output=openapi-api-stub.json
  php artisan test
'

# --- security job ---
run_step "Composer audit" bash -c '
  cd "$REPO_ROOT"
  composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
  composer audit --no-interaction
'

run_step "npm audit (runtime + dev report)" bash -c '
  cd "$REPO_ROOT"
  npm ci
  bash "$REPO_ROOT/scripts/ci/npm-audit-gates.sh"
'

# --- integration smoke ---
run_step "Integration smoke (Playwright + k6)" bash "$SCRIPT_DIR/ci/integration-smoke.sh"

# --- build job ---
run_step "Vite build" bash -c '
  cd "$REPO_ROOT"
  npm ci
  export VITE_USE_BUILD=true
  export VITE_APP_NAME="${VITE_APP_NAME:-Default Company}"
  npm run build
'

write_certification_record "$SHA" "ci-run" '{
  "phpunit": "success",
  "composer_audit": "success",
  "npm_audit": "success",
  "integration_smoke": "success",
  "vite_build": "success"
}'

log "CI PASSED — sha=$SHA log=$LOG_FILE"
