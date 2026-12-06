#!/usr/bin/env bash
# Production-safe npm audit gates:
#   - Blocking: npm audit --omit=dev --omit=optional --audit-level=high (via verify-npm-runtime-audit.mjs)
#   - Non-blocking: full dev/build advisory report (JSON artifact + warning)
#
# Source from VPS CI scripts after vps-cicd-common.sh, or run standalone from repo root.
set -euo pipefail

_npm_audit_gates_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=../lib/vps-cicd-common.sh
source "${_npm_audit_gates_dir}/../lib/vps-cicd-common.sh"

run_npm_audit_gates() {
  local report_dir="${1:-$CICD_LOG_DIR}"
  mkdir -p "$report_dir"
  local report_json="$report_dir/npm-audit-dev-report-${RUN_ID}.json"
  local runtime_json="$report_dir/npm-audit-runtime-report-${RUN_ID}.json"

  cd "$REPO_ROOT"

  log "npm audit — runtime production gate (blocking): verify-npm-runtime-audit.mjs"
  node "$REPO_ROOT/scripts/ci/verify-npm-runtime-audit.mjs"
  npm audit --omit=dev --omit=optional --json >"$runtime_json" 2>/dev/null || true
  log "Runtime audit record: $runtime_json"

  log "npm audit — dev/build advisory report (non-blocking)"
  set +e
  npm audit --json >"$report_json" 2>/dev/null
  local audit_rc=$?
  set -e

  local dev_total=0
  if [[ -f "$report_json" ]]; then
    dev_total="$(node -e "
      const fs = require('fs');
      try {
        const d = JSON.parse(fs.readFileSync(process.argv[1], 'utf8'));
        process.stdout.write(String(d.metadata?.vulnerabilities?.total ?? 0));
      } catch {
        process.stdout.write('0');
      }
    " "$report_json")"
  fi

  if [[ "$dev_total" -gt 0 ]]; then
    warn "Dev/build npm advisories: $dev_total (non-blocking). Report: $report_json"
    npm audit || true
  else
    log "No dev/build npm advisories beyond runtime scope"
  fi

  if [[ "$audit_rc" -ne 0 && "$dev_total" -eq 0 ]]; then
    err "npm audit report failed unexpectedly (exit $audit_rc)"
    return 1
  fi

  return 0
}

if [[ "${BASH_SOURCE[0]}" == "${0}" ]]; then
  require_cmd node npm
  RUN_ID="${RUN_ID:-$(date +%Y%m%d-%H%M%S)-$$}"
  run_npm_audit_gates
fi
