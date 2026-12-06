#!/usr/bin/env bash
# One-shot: k6 bottleneck + infra snapshot → deployment/load-test/final-report-<UTC>/
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

if [[ -z "${BASE_URL:-}" ]]; then
  echo "ERROR: export BASE_URL=https://your-host" >&2
  exit 1
fi
if [[ -z "${API_TOKEN:-}" ]]; then
  echo "ERROR: export API_TOKEN=your_sanctum_token" >&2
  exit 1
fi

TS="$(date -u +%Y%m%dT%H%M%SZ)"
FINAL="${ROOT}/deployment/load-test/final-report-${TS}"
mkdir -p "${FINAL}"

export ARTIFACTS_DIR="${FINAL}"

redis_probe() {
  if ! command -v redis-cli >/dev/null 2>&1; then
    return 1
  fi
  if redis-cli PING >/dev/null 2>&1; then
    return 0
  fi
  if [[ -n "${REDISCLI_AUTH:-}" ]] && redis-cli PING >/dev/null 2>&1; then
    return 0
  fi
  return 1
}

if command -v redis-cli >/dev/null 2>&1 && ! redis_probe; then
  if [[ -n "${REDIS_PASSWORD:-}" && -z "${REDISCLI_AUTH:-}" ]]; then
    export REDISCLI_AUTH="${REDIS_PASSWORD}"
  elif [[ -z "${REDISCLI_AUTH:-}" && -t 0 ]]; then
    read -rsp "Redis password (empty if none): " _rp
    echo ""
    [[ -n "${_rp}" ]] && export REDISCLI_AUTH="${_rp}"
  else
    echo "NOTE: redis-cli auth failed — set REDISCLI_AUTH or REDIS_PASSWORD and re-run collect." | tee -a "${FINAL}/NOTES.txt"
  fi
fi

echo "==> FINAL REPORT DIR: ${FINAL}"

set +e
bash "${ROOT}/deployment/load-test/run-bottleneck-with-report.sh"
K6_EC=$?
set -e

if [[ "${K6_EC}" -ne 0 ]]; then
  echo "ERROR: k6 load test failed (exit ${K6_EC}). See ${FINAL}/k6-stdout.log" >&2
  exit "${K6_EC}"
fi

INFRA_OUT="${FINAL}/infra"
set +e
bash "${ROOT}/deployment/load-test/collect-infra-metrics.sh" "${INFRA_OUT}"
COLLECT_EC=$?
set -e
if [[ "${COLLECT_EC}" -ne 0 ]]; then
  echo "WARNING: collect-infra-metrics exited ${COLLECT_EC}; partial infra files may be missing." >&2
fi

if [[ ! -s "${INFRA_OUT}/02-mysql-status.txt" ]]; then
  echo "NOTE: MySQL snapshot empty or failed — configure socket/credentials (~/.my.cnf) and re-run collect only if needed." | tee -a "${FINAL}/NOTES.txt"
fi

META="${FINAL}/RUN.txt"
{
  echo "timestamp_utc=${TS}"
  echo "base_url=${BASE_URL}"
  echo "hostname=$(hostname 2>/dev/null || true)"
} > "${META}"

SUMMARY="${FINAL}/EXTRACTED_SUMMARY.txt"
: > "${SUMMARY}"
if [[ -f "${FINAL}/k6-summary.json" ]] && command -v jq >/dev/null 2>&1; then
  {
    echo "--- http_req_duration (aggregated) ---"
    jq -r '(.metrics // .)["http_req_duration"]?.values // empty | to_entries[] | "\(.key): \(.value)"' "${FINAL}/k6-summary.json" 2>/dev/null || true
    echo ""
    echo "--- http_req_failed ---"
    jq -r '(.metrics // .)["http_req_failed"]?.values // empty | to_entries[] | "\(.key): \(.value)"' "${FINAL}/k6-summary.json" 2>/dev/null || true
    echo ""
    echo "--- http_reqs ---"
    jq -r '(.metrics // .)["http_reqs"]?.values // empty | to_entries[] | "\(.key): \(.value)"' "${FINAL}/k6-summary.json" 2>/dev/null || true
    echo ""
    echo "--- tagged (if present) ---"
    jq -r '(.metrics // {}) | keys[] | select(test("http_req_duration"))' "${FINAL}/k6-summary.json" 2>/dev/null | head -40 || true
  } >> "${SUMMARY}" || true
else
  echo "Install jq to auto-parse k6-summary.json; raw JSON is at ${FINAL}/k6-summary.json" >> "${SUMMARY}"
fi

echo ""
echo "================ REPORT READY ================"
echo "Location: ${FINAL}"
echo "  k6-summary.json"
echo "  k6-stdout.log"
echo "  infra/01-host.txt"
echo "  infra/02-mysql-status.txt"
echo "  infra/03-redis-memory.txt"
echo "  infra/04-health-sample.json"
echo "  EXTRACTED_SUMMARY.txt"
echo "  RUN.txt"
echo "=============================================="
if [[ -f "${SUMMARY}" ]]; then
  echo ""
  echo "--- KEY METRICS (see EXTRACTED_SUMMARY.txt) ---"
  cat "${SUMMARY}"
fi
