#!/usr/bin/env bash
# =============================================================================
# PHASE 2: REAL USER SIMULATION — test /login, /dashboard, /api/*, heavy endpoints
# Usage: ./deployment/performance-push/real-user-simulation.sh [BASE_URL]
# Requires: wrk. Runs mixed GET to ping, login (GET page), health, api/health.
# =============================================================================

set -e
BASE_URL="${1:-http://127.0.0.1}"
BASE_URL="${BASE_URL%/}"
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"

echo "=== Real user simulation ==="
echo "  Target: $BASE_URL"
echo ""

echo "--- 1) /ping (baseline) ---"
wrk -t12 -c200 -d20s "$BASE_URL/ping" 2>&1 | head -20
echo ""

echo "--- 2) GET /login (page load) ---"
wrk -t4 -c50 -d15s "$BASE_URL/login" 2>&1 | head -20
echo ""

echo "--- 3) GET /api/health ---"
wrk -t4 -c100 -d15s "$BASE_URL/api/health" 2>&1 | head -20
echo ""

echo "--- 4) Mixed (ping + login + api/health) via Lua ---"
if [ -f "$SCRIPT_DIR/real-user-scenarios.lua" ]; then
    wrk -t4 -c80 -d20s -s "$SCRIPT_DIR/real-user-scenarios.lua" "$BASE_URL" 2>&1 | head -25
else
    echo "  (Lua script not found; run wrk -s real-user-scenarios.lua manually)"
fi
echo ""

echo "=== Done. Review latency and Non-2xx for each endpoint. ==="
