#!/usr/bin/env bash
# Verify VPS prerequisites for self-hosted GitHub Actions runner.
set -euo pipefail

log() { echo "[verify-prerequisites] $*"; }
fail() { log "FAIL: $*"; exit 1; }
pass() { log "OK: $*"; }

command -v git >/dev/null 2>&1 || fail "git missing"
command -v curl >/dev/null 2>&1 || fail "curl missing"
command -v tar >/dev/null 2>&1 || fail "tar missing"
command -v gzip >/dev/null 2>&1 || fail "gzip missing"
command -v php >/dev/null 2>&1 || fail "php missing"
command -v composer >/dev/null 2>&1 || fail "composer missing"
command -v node >/dev/null 2>&1 || fail "node missing"
command -v npm >/dev/null 2>&1 || fail "npm missing"
command -v docker >/dev/null 2>&1 || fail "docker missing (required for k6 smoke gate)"
command -v python3 >/dev/null 2>&1 || fail "python3 missing"

php -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' || fail "PHP >= 8.2 required"
pass "PHP $(php -r 'echo PHP_VERSION;')"

for ext in sqlite mbstring xml ctype json bcmath; do
  php -m | grep -qi "^${ext}$" || fail "PHP extension missing: $ext"
done
php -m | grep -qi pdo || fail "PHP extension missing: pdo"
pass "PHP extensions"

[[ -d /var/www/dar-elkhebra ]] || fail "/var/www/dar-elkhebra missing"
[[ -d /var/www/dar-elkhebra-staging ]] || fail "/var/www/dar-elkhebra-staging missing"
[[ -f /var/www/dar-elkhebra/deploy.sh ]] || fail "production deploy.sh missing"
pass "Deploy paths"

df -h /var/lib 2>/dev/null | tail -1 || df -h / | tail -1
pass "Prerequisites complete — VPS ready for runner install"
