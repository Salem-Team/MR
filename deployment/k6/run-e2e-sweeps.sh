#!/usr/bin/env bash
# تشغيل من الـ VPS: bash /root/run-e2e-sweeps.sh
set -euo pipefail
: "${BASE_URL:?}"
: "${K6_EMAIL:?}"
: "${K6_PASSWORD:?}"
SCRIPT="${1:-/root/k6-e2e-crm-writes.js}"
for v in 10 25 50 75; do
  case "$v" in
    10) pace=6 ;;
    25) pace=10 ;;
    50) pace=14 ;;
    75) pace=20 ;;
  esac
  export K6_VUS=$v K6_DURATION="${K6_DURATION:-3m}" K6_ITER_PACE_SEC=$pace
  echo "========== K6 E2E VUS=$v PACE=$pace =========="
  k6 run --summary-export "/root/k6-e2e-${v}vu.json" "$SCRIPT" || true
  echo ""
done
ls -la /root/k6-e2e-*vu.json 2>/dev/null || true
