#!/usr/bin/env bash
# k6 certification tiers 10 → 50 → 100 against one high-concurrency base URL (Docker web on :8080).
# Usage: ./deployment/k6/run-cert-all-tiers-performance.sh [BASE_URL]
# Remote (HTTPS/non-localhost): uses qa.super@tenant.example.test only — production DB has no qa.k6.* pool unless seeded.
set -euo pipefail
BASE="${1:-http://127.0.0.1:8080}"
BASE="${BASE%/}"
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"
export LOAD_TEST_RELAX_API_LOGIN=true

is_local_base() {
  case "${BASE}" in
    http://127.0.0.1*|http://localhost*|https://127.0.0.1*|https://localhost*) return 0 ;;
    *) return 1 ;;
  esac
}

for v in 10 50 100; do
  echo "=== k6 cert tier VUs=${v} BASE=${BASE} ==="
  if is_local_base; then
    k6 run \
      -e "BASE_URL=${BASE}" \
      -e "K6_BASE_URL_POOL=${BASE}" \
      -e "K6_CERT_MODE=1" \
      -e "K6_MULTI_USER=1" \
      -e "K6_POOL_COUNT=${v}" \
      -e "K6_POOL_PASSWORD=QaSuper_Cert_2026!" \
      -e "K6_PLATEAU_VUS=${v}" \
      -e "API_EMAIL=qa.super@tenant.example.test" \
      -e "API_PASSWORD=QaSuper_Cert_2026!" \
      scripts/load-test-api-v1.js
  else
    # طلبان لكل iteration × N من VU تحت نفس api:user — حدّ Laravel ~300/د ≈ 5 طلبات/ث.
    ITER_SLEEP=$(awk -v n="$v" 'BEGIN { x = (n * 2 / 4.8) - 0.12; if (x < 0.35) x = 0.35; printf "%.2f", x }')
    # POST /api/v1/auth/login: throttle ~10/دقيقة لكل IP — توزيع أول تسجيل دخول لكل VU (ثوانٍ بين VU).
    MID=$(( v * 7 + 240 ))
    if [ "$MID" -lt 150 ]; then MID=150; fi
    k6 run \
      -e "BASE_URL=${BASE}" \
      -e "K6_CERT_MODE=1" \
      -e "K6_MULTI_USER=0" \
      -e "K6_POOL_COUNT=0" \
      -e "K6_REUSE_SETUP_TOKEN=0" \
      -e "K6_PLATEAU_VUS=${v}" \
      -e "K6_PLATEAU_MID_SEC=${MID}" \
      -e "K6_LOGIN_SPACING_SEC=7" \
      -e "K6_ITER_SLEEP_SEC=${ITER_SLEEP}" \
      -e "API_EMAIL=qa.super@tenant.example.test" \
      -e "API_PASSWORD=QaSuper_Cert_2026!" \
      scripts/load-test-api-v1.js
  fi
done

echo "All tiers completed OK."
