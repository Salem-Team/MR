#!/usr/bin/env bash
# Run k6 stress script and store JSON summary under deployment/k6/results/
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
OUT="${ROOT}/deployment/k6/results/k6-stress-$(date +%Y%m%d-%H%M%S).json"
mkdir -p "$(dirname "$OUT")"
BASE="${BASE_URL:-http://127.0.0.1:8000}"
export BASE_URL="$BASE"
if ! command -v k6 &>/dev/null; then
  echo "Install k6: https://k6.io/docs/get-started/installation/"
  exit 1
fi
k6 run --out "json=${OUT}" "${ROOT}/deployment/k6/stress-login-health.js"
echo "Wrote ${OUT}"
