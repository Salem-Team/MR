#!/usr/bin/env bash
set -u

CAP="${1:?usage: run-cap-monitored-vps.sh <cap>}"
cd /var/www/dar-elkhebra

SUMMARY="/tmp/k6-full-cap${CAP}.json"
K6LOG="/tmp/k6-full-cap${CAP}.log"
MONLOG="/tmp/monitor-cap${CAP}.log"
: > "$MONLOG"

TEST_USERS_JSON="$(<storage/app/loadtest-credentials.json)" \
HOST_HEADER=dar-elkhebra.rootk-eg.com \
BASE_URL=https://dar-elkhebra.rootk-eg.com \
ORIGIN_URL=https://dar-elkhebra.rootk-eg.com \
STAGE_MAX_TARGET="$CAP" \
k6 run --summary-export "$SUMMARY" load-tests/dar-elkhebra-real-user-flow.js > "$K6LOG" 2>&1 &
K6PID=$!

echo "k6_pid=$K6PID cap=$CAP" >> "$MONLOG"
while kill -0 "$K6PID" 2>/dev/null; do
  TS="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  CPU="$(top -bn1 2>/dev/null | awk '/Cpu\\(s\\)/{print 100-$8; exit} /%Cpu\\(s\\)/{print 100-$8; exit}')"
  [ -n "${CPU:-}" ] || CPU="0"
  MEM="$(free -m 2>/dev/null | awk 'NR==2{printf("used=%sMB free=%sMB",$3,$4)}')"
  [ -n "${MEM:-}" ] || MEM="mem_unavailable"
  PHPFPM="$(ps -C php-fpm --no-headers 2>/dev/null | wc -l)"
  MYSQL="$(mysqladmin status 2>/dev/null | sed -E 's/[[:space:]]+/ /g' || true)"
  [ -n "${MYSQL:-}" ] || MYSQL="mysqladmin_unavailable"
  echo "$TS cpu=${CPU}% mem=${MEM} php_fpm_procs=${PHPFPM} mysql_status=${MYSQL}" >> "$MONLOG"

  if [ "${CPU%.*}" -ge 90 ]; then
    echo "$TS stop_condition=cpu_over_90" >> "$MONLOG"
    kill "$K6PID" || true
    break
  fi
  sleep 15
done

wait "$K6PID" || true

python3 - "$SUMMARY" "$CAP" <<'PY'
import json, sys
summary_path, cap = sys.argv[1], sys.argv[2]
with open(summary_path, "r", encoding="utf-8") as f:
    d = json.load(f)
m = d["metrics"]
def val(key, field="value"):
    return m.get(key, {}).get(field)
print(f"CAP {cap}")
print("http_reqs_rate", m["http_reqs"]["rate"])
print("http_req_duration_avg_ms", m["http_req_duration"]["avg"])
print("http_req_duration_p95_ms", m["http_req_duration"]["p(95)"])
print("http_req_failed_all", val("http_req_failed"))
print("http_req_failed_critical", val("http_req_failed{flow:critical}"))
print("login_success_rate", val("login_success_rate"))
print("session_break_rate", val("session_break_rate"))
PY

echo "MONITOR_LOG=$MONLOG"
echo "SUMMARY_JSON=$SUMMARY"
