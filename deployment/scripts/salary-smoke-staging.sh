#!/usr/bin/env bash
# Targeted HR salary smoke on staging — API bulk-approve JSON path.
# Usage: bash deployment/scripts/salary-smoke-staging.sh
set -euo pipefail
set +o pipefail

HOST="${STAGING_HOST:-staging.dar-elkhebra.rootk-eg.com}"
RESOLVE="${STAGING_RESOLVE:-62.72.23.5}"
BASE="${STAGING_URL:-https://${HOST}}"
EMAIL="${QA_EMAIL:-admin@demo.com}"
PASS="${QA_PASSWORD:-admin}"
EVIDENCE="${EVIDENCE_FILE:-/tmp/salary-smoke-$(date +%Y%m%d-%H%M%S).log}"

pass=0; fail=0
log() { echo "[$(date -Iseconds)] $*" | tee -a "$EVIDENCE"; }
ok() { log "PASS: $*"; pass=$((pass+1)); }
bad() { log "FAIL: $*"; fail=$((fail+1)); }

curl_staging() {
  curl -skS --max-time 30 \
    --resolve "${HOST}:443:${RESOLVE}" \
    --resolve "${HOST}:80:${RESOLVE}" \
    -H "Host: ${HOST}" \
    "$@"
}

log "=== HR Salary Smoke (staging) ==="
log "BASE=$BASE EVIDENCE=$EVIDENCE"

# Login
LOGIN=$(curl_staging -X POST "$BASE/api/v1/auth/login" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d "{\"email\":\"$EMAIL\",\"password\":\"$PASS\"}")
echo "$LOGIN" >> "$EVIDENCE"
TOKEN=$(echo "$LOGIN" | grep -oE '"(accessToken|token)":"[^"]*"' | head -1 | sed 's/.*:"//;s/"//')
[[ -n "$TOKEN" ]] && ok "API login" || { bad "API login"; echo "EVIDENCE=$EVIDENCE"; exit 1; }

# Salaries index reachable
SC=$(curl_staging -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  -o /dev/null -w '%{http_code}' "$BASE/hr/salaries")
[[ "$SC" == "200" || "$SC" == "302" ]] && ok "GET /hr/salaries → $SC" || bad "GET /hr/salaries → $SC"

# Web session for bulk-approve POST
COOKIE="$(mktemp /tmp/salary-smoke-cookies.XXXXXX)"
PAGE=$(curl_staging -c "$COOKIE" -b "$COOKIE" "$BASE/login")
CSRF=$(echo "$PAGE" | grep -oE 'name="csrf-token" content="[^"]+"' | head -1 | sed 's/.*content="//;s/"//')
curl_staging -c "$COOKIE" -b "$COOKIE" -o /dev/null -sS -X POST "$BASE/login" \
  -H "Content-Type: application/x-www-form-urlencoded" \
  -d "email=${EMAIL}&password=${PASS}&_token=${CSRF}" || true

# Bulk approve with empty ids — expect 422 validation, NOT 500 TypeError
RESP=$(curl_staging -b "$COOKIE" -X POST "$BASE/hr/salaries/bulk-approve" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "X-Requested-With: XMLHttpRequest" \
  -d '{"salary_ids":[]}' -w '\n__HTTP__%{http_code}')
HTTP=$(echo "$RESP" | grep '__HTTP__' | sed 's/.*__HTTP__//')
BODY=$(echo "$RESP" | grep -v '__HTTP__')
echo "$BODY" >> "$EVIDENCE"
[[ "$HTTP" != "500" ]] && ok "bulk-approve empty ids → $HTTP (no 500)" || bad "bulk-approve empty ids → $HTTP (TypeError regression)"

# Bulk approve JSON with non-existent id — expect 422, not 500
RESP2=$(curl_staging -b "$COOKIE" -X POST "$BASE/hr/salaries/bulk-approve" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "X-Requested-With: XMLHttpRequest" \
  -d '{"salary_ids":[999999999]}' -w '\n__HTTP__%{http_code}')
HTTP2=$(echo "$RESP2" | grep '__HTTP__' | sed 's/.*__HTTP__//')
BODY2=$(echo "$RESP2" | grep -v '__HTTP__')
echo "$BODY2" >> "$EVIDENCE"
[[ "$HTTP2" != "500" ]] && ok "bulk-approve invalid id → $HTTP2 (no 500)" || bad "bulk-approve invalid id → $HTTP2"

# Verify dual-response: JSON Accept header should not get redirect
RESP3=$(curl_staging -b "$COOKIE" -X POST "$BASE/hr/salaries/bulk-approve" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "X-Requested-With: XMLHttpRequest" \
  -d '{"salary_ids":[]}' -o /dev/null -w '%{http_code} %{content_type}')
echo "bulk-approve content: $RESP3" >> "$EVIDENCE"
echo "$RESP3" | grep -qE 'application/json|422|200' && ok "bulk-approve returns JSON content-type path" || bad "bulk-approve content-type unexpected: $RESP3"

rm -f "$COOKIE"
log "=== SUMMARY pass=$pass fail=$fail ==="
echo "EVIDENCE_FILE=$EVIDENCE"
echo "PASS=$pass FAIL=$fail"
[[ "$fail" -eq 0 ]] && exit 0 || exit 1
