#!/usr/bin/env bash
# =============================================================================
# wrk — طبقة التطبيق (Tier B/C/D). انظر WRK-APP-LAYER-BENCHMARK-GUIDE.md
#
# Usage:
#   export BASE_URL="https://staging.example.com"
#   PHASE=tier-b bash deployment/wrk-app-layer-benchmark.sh
#   # أو: chmod +x deployment/wrk-app-layer-benchmark.sh && PHASE=tier-b ./deployment/wrk-app-layer-benchmark.sh
#
#   export TOKEN="sanctum_plain_text_token"   # من curl login (مرة واحدة)
#   PHASE=tier-c bash deployment/wrk-app-layer-benchmark.sh
#   PHASE=tier-d bash deployment/wrk-app-layer-benchmark.sh
#
#   PHASE=all bash deployment/wrk-app-layer-benchmark.sh   # يشغّل B ثم C/D إن وُجد TOKEN
#
# Env overrides:
#   THREADS=8 CONN=100 DURATION=30s
#   CRM_CONN=20  (Tier D فقط — أقل اتصالات بسبب throttle)
# =============================================================================
set -euo pipefail

if ! command -v wrk >/dev/null 2>&1; then
  echo "error: wrk not found. Install wrk on the host running this script." >&2
  exit 1
fi

BASE_URL="${BASE_URL:?Set BASE_URL, e.g. export BASE_URL=https://staging.example.com}"
BASE_URL="${BASE_URL%/}"
PHASE="${PHASE:-tier-b}"
THREADS="${THREADS:-8}"
CONN="${CONN:-100}"
DURATION="${DURATION:-30s}"
CRM_CONN="${CRM_CONN:-20}"

run_wrk() {
  local url=$1
  shift
  echo ""
  echo "=== wrk $url ==="
  wrk -t"$THREADS" -c"$CONN" -d"$DURATION" --latency "$@" "$url" || true
}

run_wrk_crm() {
  local url=$1
  shift
  echo ""
  echo "=== wrk (CRM throttle-aware c=$CRM_CONN) $url ==="
  wrk -t"$THREADS" -c"$CRM_CONN" -d"$DURATION" --latency "$@" "$url" || true
}

tier_b() {
  echo ">>> Tier B: /api/health/detailed"
  run_wrk "$BASE_URL/api/health/detailed"
  echo ">>> Tier B: /api/health/metrics"
  run_wrk "$BASE_URL/api/health/metrics"
}

tier_c() {
  local token="${TOKEN:-}"
  if [[ -z "$token" ]]; then
    echo "error: PHASE=tier-c requires TOKEN (Sanctum plainTextToken)." >&2
    exit 1
  fi
  echo ">>> Tier C: /api/v1/auth/user (Bearer)"
  run_wrk "$BASE_URL/api/v1/auth/user" \
    -H "Authorization: Bearer $token" \
    -H "Accept: application/json"
}

tier_d() {
  local token="${TOKEN:-}"
  if [[ -z "$token" ]]; then
    echo "error: PHASE=tier-d requires TOKEN." >&2
    exit 1
  fi
  echo ">>> Tier D: /api/v1/crm/dashboard (expect 429 if throttle exceeded)"
  run_wrk_crm "$BASE_URL/api/v1/crm/dashboard" \
    -H "Authorization: Bearer $token" \
    -H "Accept: application/json"
}

echo "BASE_URL=$BASE_URL PHASE=$PHASE threads=$THREADS conn=$CONN duration=$DURATION"
if [[ "$BASE_URL" != *staging* ]] && [[ "${ALLOW_PROD_WRK:-0}" != "1" ]]; then
  echo "warning: BASE_URL does not contain 'staging'. Set ALLOW_PROD_WRK=1 only if ops approved load on this host." >&2
fi

case "$PHASE" in
  tier-b) tier_b ;;
  tier-c) tier_c ;;
  tier-d) tier_d ;;
  all)
    tier_b
    if [[ -n "${TOKEN:-}" ]]; then
      tier_c
      tier_d
    else
      echo ""
      echo ">>> Skipping tier-c / tier-d (TOKEN unset). Export TOKEN and re-run PHASE=all or run tier-c separately."
    fi
    ;;
  *)
    echo "error: unknown PHASE=$PHASE (use tier-b, tier-c, tier-d, all)" >&2
    exit 1
    ;;
esac

echo ""
echo "Done. Paste output into WRK-APP-LAYER-RESULTS-TEMPLATE.md if recording a run."
