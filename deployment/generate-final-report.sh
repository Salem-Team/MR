#!/usr/bin/env bash
# =============================================================================
# Phase 15: Generate FINAL PERFORMANCE REPORT from load test
# Usage: ./deployment/generate-final-report.sh [BASE_URL] [OUTPUT_MD]
# Runs load-test-extreme.sh, parses wrk output, writes markdown report.
# =============================================================================

set -e
BASE_URL="${1:-http://127.0.0.1}"
OUTPUT="${2:-FINAL-PERFORMANCE-REPORT.md}"
BASE_URL="${BASE_URL%/}"

echo "=== Running load test (400, 800, 1200 conn) for final report ==="
TMP=$(mktemp)
run() {
    wrk -t12 -c"$1" -d30s "$BASE_URL/ping" 2>&1 | tee -a "$TMP"
}
run 400
echo ""
run 800
echo ""
run 1200
echo ""

# Parse best RPS and latency from wrk output (Lua script or grep)
BEST_RPS=$(grep -oP 'Requests/sec:\s+\K[\d.]+' "$TMP" 2>/dev/null | sort -rn | head -1)
LATENCY_LINE=$(grep -oP 'Latency\s+[\d.]+\w+\s+[\d.]+\w+\s+[\d.]+\w+' "$TMP" 2>/dev/null | tail -1)
NON2XX=$(grep -oP 'Non-2xx responses:\s+\K\d+' "$TMP" 2>/dev/null | awk '{s+=$1} END {print s+0}')
rm -f "$TMP"

TIMESTAMP=$(date -u '+%Y-%m-%d %H:%M UTC' 2>/dev/null || date '+%Y-%m-%d %H:%M')
cat > "$OUTPUT" << EOF
# Final Performance Report — Dar-Elkhebra CRM

**Generated:** $TIMESTAMP  
**Target URL:** $BASE_URL/ping  
**Test:** wrk -t12 -c400/800/1200 -d30s each

---

## Results

| Metric | Value |
|--------|--------|
| **Max req/s** | ${BEST_RPS:-N/A} |
| **Latency (sample)** | ${LATENCY_LINE:-N/A} |
| **Non-2xx responses** | ${NON2XX:-0} |
| **Error rate** | $( [ -n "$NON2XX" ] && [ "$NON2XX" -gt 0 ] && echo ">0%" || echo "0%" ) |

---

## Target Checklist

- [ ] **≥1000 req/s** — $( [ -n "$BEST_RPS" ] && awk -v r="$BEST_RPS" 'BEGIN{print (r+0>=1000) ? "✅ Met" : "❌ Not met"}' || echo "N/A" )
- [ ] **0% errors** — $( [ -n "$NON2XX" ] && [ "$NON2XX" -eq 0 ] && echo "✅" || echo "❌" )
- [ ] **Stable at 1500+ concurrent** — Run stress-test-extreme.sh and verify no crash

---

## Bottlenecks Fixed (fill manually)

- Redis (cache, session, queue)
- OPcache + JIT
- PHP-FPM tuning (max_children, spare)
- Nginx worker_connections, FastCGI cache
- Database indexes (dashboard, invoices, attendances, payments)
- DashboardService single-query aggregates
- Queue workers (Supervisor)

---

*For full deployment steps see deployment/PERFORMANCE-DEPLOYMENT-MASTER.md*
EOF

echo "Report written to: $OUTPUT"
cat "$OUTPUT"
