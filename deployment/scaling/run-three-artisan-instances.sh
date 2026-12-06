#!/usr/bin/env bash
# Run three Laravel HTTP workers on 8001–8003 (lab / staging behind nginx LB).
# Production: prefer PHP-FPM pools (see nginx-fastcgi-multi-pool.example.conf).
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-1}"

for port in 8001 8002 8003; do
  echo "Starting php artisan serve on 0.0.0.0:${port}"
  php artisan serve --host=0.0.0.0 --port="${port}" &
done

echo "Backends up. Nginx should listen on :80 and proxy to 127.0.0.1:8001–8003"
wait
