#!/usr/bin/env bash
# VPS-native release certification — equivalent of reusable-release-gates.yml + release-certification.yml
# Usage: ./scripts/release-certification.sh [git-ref]
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/vps-cicd-common.sh
source "$SCRIPT_DIR/lib/vps-cicd-common.sh"

GIT_REF="${1:-main}"
SHA="$(resolve_git_sha "$GIT_REF")"
LOG_FILE="$CICD_LOG_DIR/release-certification-${RUN_ID}.log"
exec > >(tee -a "$LOG_FILE") 2>&1

GATE_COMPOSER=success
GATE_NPM=success
GATE_TEST=success
GATE_MIGRATION=success
GATE_SMOKE=success
GATE_BUILD=success

fail_gate() {
  local name="$1"
  err "Gate failed: $name"
  case "$name" in
    composer_audit) GATE_COMPOSER=failure ;;
    npm_audit) GATE_NPM=failure ;;
    phpunit) GATE_TEST=failure ;;
    migration_validation) GATE_MIGRATION=failure ;;
    integration_smoke) GATE_SMOKE=failure ;;
    vite_build) GATE_BUILD=failure ;;
  esac
  write_certification_record "$SHA" "release-certification" "{
  \"composer_audit\": \"$GATE_COMPOSER\",
  \"npm_audit\": \"$GATE_NPM\",
  \"phpunit\": \"$GATE_TEST\",
  \"migration_validation\": \"$GATE_MIGRATION\",
  \"playwright_k6_smoke\": \"$GATE_SMOKE\",
  \"vite_build\": \"$GATE_BUILD\"
}"
  exit 1
}

log "Release certification started — ref=$GIT_REF sha=$SHA"
require_cmd php composer node npm git curl docker python3

cd "$REPO_ROOT"
git -C "$REPO_ROOT" fetch origin "${GIT_REF%%/*}" 2>/dev/null || true
git -C "$REPO_ROOT" checkout --detach "$SHA" 2>/dev/null || git -C "$REPO_ROOT" checkout --detach "$SHA"

run_step "Gate — Composer audit" bash -c '
  cd "$REPO_ROOT"
  composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
  composer audit --no-interaction
' || fail_gate composer_audit

run_step "Gate — npm audit (runtime high+)" bash -c '
  cd "$REPO_ROOT"
  npm ci
  bash "$REPO_ROOT/scripts/ci/npm-audit-gates.sh"
' || fail_gate npm_audit

run_step "Gate — PHPUnit" bash -c '
  cd "$REPO_ROOT"
  composer install --no-interaction --prefer-dist --optimize-autoloader
  prepare_laravel_ci_env
  php artisan test
' || fail_gate phpunit

run_step "Gate — Migration validation" bash -c '
  cd "$REPO_ROOT"
  composer install --no-interaction --prefer-dist --optimize-autoloader
  cp .env.example .env
  php artisan key:generate --no-interaction
  touch database/database.sqlite
  php artisan migrate --force --no-interaction
  php artisan migrate:status --no-interaction | tee "$CICD_LOG_DIR/migration-status-${RUN_ID}.txt"
  if php artisan migrate:status --no-interaction | grep -q Pending; then
    die "Pending migrations detected"
  fi
' || fail_gate migration_validation

run_step "Gate — Playwright + k6 smoke" bash "$SCRIPT_DIR/ci/integration-smoke.sh" || fail_gate integration_smoke

run_step "Gate — Vite build + artifact" bash -c '
  build_frontend_artifact
' || fail_gate vite_build

write_certification_record "$SHA" "release-certification" '{
  "composer_audit": "success",
  "npm_audit": "success",
  "phpunit": "success",
  "migration_validation": "success",
  "playwright_k6_smoke": "success",
  "vite_build": "success"
}'

log "Release certification PASSED — sha=$SHA"
log "Artifact: $REPO_ROOT/public-build.tgz"
log "Record: $CERT_DIR/release-certification-${SHA}.json"
