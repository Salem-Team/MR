#!/usr/bin/env bash
# Phase 0 — full system snapshot for concurrent-login / 503 / OOM incidents.
# Run ON THE VPS: DEPLOY_PATH=/var/www/dar-elkhebra sudo bash deployment/scripts/incident-snapshot.sh
# Output: /tmp/incident-snapshot-*.txt (attach before/after fixes for root-cause proof).
set -uo pipefail

DEPLOY_PATH="${DEPLOY_PATH:-/var/www/dar-elkhebra}"
OUT="/tmp/incident-snapshot-$(date +%Y%m%d-%H%M%S).txt"

run_section() {
  echo ""
  echo "######## $1 ########"
  shift
  "$@" 2>&1 || true
}

{
  run_section "DATE" date -Is
  run_section "UNAME" uname -a

  run_section "TOP batch" top -b -n1
  echo "(htop is interactive — run manually if installed)"
  run_section "FREE -m" free -m
  run_section "UPTIME" uptime
  run_section "DF -h" df -h
  run_section "ULIMIT -n" bash -c 'ulimit -n'

  run_section "PS top MEM head" bash -c 'ps aux --sort=-%mem | head -20'
  run_section "PS top CPU head" bash -c 'ps aux --sort=-%cpu | head -20'

  run_section "SS -s" ss -s
  if command -v netstat >/dev/null 2>&1; then
    run_section "NETSTAT lines count" bash -c 'netstat -an 2>/dev/null | wc -l'
  fi

  run_section "DMESG tail 50" bash -c 'dmesg 2>/dev/null | tail -n 50'
  run_section "DMESG kill/oom" bash -c 'dmesg 2>/dev/null | grep -iE "kill|oom|out of memory" | tail -n 50'

  run_section "JOURNALCTL -xe tail" journalctl -xe --no-pager -n 100
  for u in php8.4-fpm php8.3-fpm php8.2-fpm php-fpm; do
    if systemctl is-active --quiet "$u" 2>/dev/null; then
      run_section "JOURNAL $u" journalctl -u "$u" --no-pager -n 100
    fi
  done
  run_section "JOURNAL nginx" journalctl -u nginx --no-pager -n 100
  for dbu in mysql mariadb; do
    if systemctl is-active --quiet "$dbu" 2>/dev/null; then
      run_section "JOURNAL $dbu" journalctl -u "$dbu" --no-pager -n 100
    fi
  done
  if systemctl is-active --quiet redis-server 2>/dev/null || systemctl is-active --quiet redis 2>/dev/null; then
    run_section "JOURNAL redis" journalctl -u redis-server --no-pager -n 80 2>/dev/null || journalctl -u redis --no-pager -n 80 2>/dev/null || true
  fi

  run_section "REDIS ping" bash -c 'redis-cli ping 2>/dev/null || echo "redis-cli missing or not running"'

  if [[ -f "$DEPLOY_PATH/storage/logs/laravel.log" ]]; then
    run_section "LARAVEL.LOG tail 200" tail -n 200 "$DEPLOY_PATH/storage/logs/laravel.log"
  else
    echo "missing $DEPLOY_PATH/storage/logs/laravel.log"
  fi

  if [[ -f "$DEPLOY_PATH/.env" ]]; then
    run_section ".env drivers (no secrets)" grep -E '^(SESSION_DRIVER|CACHE_STORE|QUEUE_CONNECTION|DB_CONNECTION|REDIS_HOST|REDIS_PORT)=' "$DEPLOY_PATH/.env"
  fi
} | tee "$OUT"

echo "Wrote: $OUT"
echo "CLASSIFY using deployment/scripts/incident-classify-hints.sh (same machine)."
