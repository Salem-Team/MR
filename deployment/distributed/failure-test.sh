#!/usr/bin/env bash
# =============================================================================
# PHASE 8: FAILURE TEST — kill one app server, verify no downtime
# Run from a machine that can reach LB. Requires wrk.
# Usage: ./failure-test.sh [LB_URL] [BACKEND_TO_KILL]
# BACKEND_TO_KILL: e.g. 127.0.0.1:9002 or app2 — you manually stop that service, then run this.
# =============================================================================

set -e
LB_URL="${1:-http://127.0.0.1}"
LB_URL="${LB_URL%/}"
echo "=== Failure test ==="
echo "  1) Start load: wrk -t16 -c500 -d120s $LB_URL/ping"
echo "  2) While wrk runs, KILL ONE app server (e.g. stop PHP-FPM app2, or stop one app VM)"
echo "  3) Verify: wrk output shows 0% Non-2xx or only brief spike; no sustained errors"
echo "  4) Restore the killed node; verify traffic resumes to it"
echo ""
echo "  Running 30s baseline (no failure)..."
wrk -t16 -c500 -d30s "$LB_URL/ping" 2>&1
echo ""
echo "  NOW: kill one backend (e.g. systemctl stop php8.3-fpm@app2), then run:"
echo "  wrk -t16 -c500 -d60s $LB_URL/ping"
echo "  Expected: requests continue; Non-2xx may briefly increase then 0. No downtime."
echo "  Restore backend and re-run wrk to confirm both nodes serve."
echo "=============================================="
