#!/usr/bin/env bash
# Short ramped run (~2–3 min) for shared hosts. Full profile: run-full-staged-vps.sh (unset COMPACT_STAGES).
set -euo pipefail
cd "$(dirname "$0")/.."
export TEST_USERS_JSON="$(cat storage/app/loadtest-credentials.json)"
export HOST_HEADER="${HOST_HEADER:-dar-elkhebra.rootk-eg.com}"
export BASE_URL="${BASE_URL:-https://${HOST_HEADER}}"
export ORIGIN_URL="${ORIGIN_URL:-$BASE_URL}"
export COMPACT_STAGES=1
unset SMOKE
k6 run --summary-export /tmp/k6-compact-summary.json "$(dirname "$0")/dar-elkhebra-real-user-flow.js"
