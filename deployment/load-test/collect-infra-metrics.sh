#!/usr/bin/env bash
# Sample infrastructure metrics while load test runs (execute ON the application server via SSH).
# Safe read-only probes. Run in a second terminal during k6, or wrap in a loop.
#
# Usage:
#   bash deployment/load-test/collect-infra-metrics.sh [output_dir]
#
set -euo pipefail

OUT="${1:-./deployment/load-test/artifacts/infra-snapshot-$(date -u +%Y%m%dT%H%M%SZ)}"
mkdir -p "${OUT}"
STAMP="$(date -u +%Y-%m-%dT%H:%M:%SZ)"

{
  echo "# collect-infra-metrics ${STAMP}"
  echo "## loadavg"
  cat /proc/loadavg 2>/dev/null || uptime
  echo "## memory"
  free -h 2>/dev/null || vm_stat 2>/dev/null || true
  echo "## php-fpm processes (count)"
  pgrep -c php-fpm 2>/dev/null || pgrep -c "php-fpm" 2>/dev/null || echo "n/a"
  echo "## top php-fpm (if ps available)"
  ps aux 2>/dev/null | head -1
  ps aux 2>/dev/null | grep -E '[p]hp-fpm|[p]hp-fpm:' | head -20 || true
} > "${OUT}/01-host.txt"

if command -v mysql >/dev/null 2>&1; then
  mysql -N -e "SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected','Threads_running','Max_used_connections');" 2>/dev/null > "${OUT}/02-mysql-status.txt" || true
  mysql -N -e "SHOW VARIABLES WHERE Variable_name IN ('max_connections');" 2>/dev/null >> "${OUT}/02-mysql-status.txt" || true
fi

if command -v mariadb >/dev/null 2>&1 && [[ ! -s "${OUT}/02-mysql-status.txt" ]]; then
  mariadb -N -e "SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected','Threads_running','Max_used_connections');" 2>/dev/null > "${OUT}/02-mysql-status.txt" || true
fi

if command -v redis-cli >/dev/null 2>&1; then
  redis-cli INFO memory 2>/dev/null > "${OUT}/03-redis-memory.txt" || true
  redis-cli INFO stats 2>/dev/null >> "${OUT}/03-redis-memory.txt" || true
  redis-cli INFO cpu 2>/dev/null >> "${OUT}/03-redis-memory.txt" || true
fi

if command -v curl >/dev/null 2>&1; then
  curl -sS -m 5 "${HEALTH_URL:-http://127.0.0.1/api/health}" 2>/dev/null | head -c 4000 > "${OUT}/04-health-sample.json" || true
fi

echo "Wrote: ${OUT}/"
