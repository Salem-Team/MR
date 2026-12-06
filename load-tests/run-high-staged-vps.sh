#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export TEST_USERS_JSON="$(cat storage/app/loadtest-credentials.json)"
export HOST_HEADER="${HOST_HEADER:-dar-elkhebra.rootk-eg.com}"
export BASE_URL="${BASE_URL:-https://${HOST_HEADER}}"
export ORIGIN_URL="${ORIGIN_URL:-$BASE_URL}"
export COMPACT_HIGH_STAGES=1
unset SMOKE
k6 run --summary-export /tmp/k6-high-summary.json "$(dirname "$0")/dar-elkhebra-real-user-flow.js"
