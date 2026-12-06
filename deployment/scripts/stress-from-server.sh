#!/usr/bin/env bash
# Run ON THE VPS against public URL or https://127.0.0.1 with Host header.
# Example: sudo bash deployment/scripts/stress-from-server.sh https://dar-elkhebra.rootk-eg.com
set -euo pipefail
BASE="${1:?Usage: $0 https://your-domain}"
THREADS="${WRK_THREADS:-4}"
CONN="${WRK_CONN:-100}"
DURATION="${WRK_DURATION:-60s}"

if ! command -v wrk &>/dev/null; then
  echo "Install wrk: apt-get install -y wrk"
  exit 1
fi

echo "=== Baseline /ping ($THREADS threads, $CONN conns, $DURATION) ==="
wrk -t"$THREADS" -c"$CONN" -d"$DURATION" --timeout 15s "${BASE%/}/ping"

echo "=== /api/health ==="
wrk -t"$THREADS" -c"$CONN" -d30s --timeout 10s "${BASE%/}/api/health"
