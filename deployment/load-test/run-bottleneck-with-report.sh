#!/usr/bin/env bash
# Production-style k6 ramp (200→500→1000 VUs) with JSON summary export.
# Run ON a machine that has k6 AND network access to BASE_URL (your VPS or staging).
#
# Usage:
#   export BASE_URL=https://staging.example.com
#   export LOAD_TEST_EMAIL=user@example.com
#   export LOAD_TEST_PASSWORD=secret
#   # Server: API_MACHINE_CLIENT_BEARER=true (and optionally API_REFRESH_TOKENS_ENABLED=true)
#   # Legacy: export API_TOKEN=... (static Sanctum token — not recommended)
#   bash deployment/load-test/run-bottleneck-with-report.sh
#
# Optional:
#   ARTIFACTS_DIR=./deployment/load-test/artifacts/run-20260412
#
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

BASE_URL="${BASE_URL:-}"
API_TOKEN="${API_TOKEN:-}"
LOAD_TEST_EMAIL="${LOAD_TEST_EMAIL:-}"
LOAD_TEST_PASSWORD="${LOAD_TEST_PASSWORD:-}"
TS="$(date -u +%Y%m%dT%H%M%SZ)"
ARTIFACTS_DIR="${ARTIFACTS_DIR:-${ROOT}/deployment/load-test/artifacts/run-${TS}}"

if [[ -z "${BASE_URL}" ]]; then
  echo "ERROR: Set BASE_URL=https://your-host" >&2
  exit 1
fi

if [[ -z "${API_TOKEN:-}" ]] && [[ -z "${LOAD_TEST_EMAIL:-}" || -z "${LOAD_TEST_PASSWORD:-}" ]]; then
  echo "WARNING: No API_TOKEN and no LOAD_TEST_EMAIL/PASSWORD — k6 hits only /api/health + /ping (no CRM load)." >&2
fi

mkdir -p "${ARTIFACTS_DIR}"

SUMMARY_JSON="${ARTIFACTS_DIR}/k6-summary.json"
ENV_SNAPSHOT="${ARTIFACTS_DIR}/env-snapshot.txt"

{
  echo "BASE_URL=${BASE_URL}"
  echo "API_TOKEN_SET=$([[ -n "${API_TOKEN}" ]] && echo yes || echo no)"
  echo "LOAD_TEST_LOGIN_SET=$([[ -n "${LOAD_TEST_EMAIL}" && -n "${LOAD_TEST_PASSWORD}" ]] && echo yes || echo no)"
  echo "HOSTNAME=$(hostname 2>/dev/null || echo unknown)"
  echo "DATE_UTC=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
} > "${ENV_SNAPSHOT}"

echo "==> Artifacts: ${ARTIFACTS_DIR}"
echo "==> k6 post-login-bottleneck-ramp.js"

k6 run \
  --summary-export "${SUMMARY_JSON}" \
  --summary-trend-stats "p(50),p(90),p(95),p(99),avg,min,max" \
  --summary-mode full \
  -e "BASE_URL=${BASE_URL}" \
  -e "API_TOKEN=${API_TOKEN}" \
  -e "LOAD_TEST_EMAIL=${LOAD_TEST_EMAIL}" \
  -e "LOAD_TEST_PASSWORD=${LOAD_TEST_PASSWORD}" \
  "${ROOT}/deployment/k6/post-login-bottleneck-ramp.js" \
  | tee "${ARTIFACTS_DIR}/k6-stdout.log"

echo "==> Wrote: ${SUMMARY_JSON}"
echo "==> Next: on the app server (SSH), run: bash deployment/load-test/collect-infra-metrics.sh"
echo "    (during a second test window, or use sar/vmstat from OS packages)"
