#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export TEST_USERS_JSON="$(cat storage/app/loadtest-credentials.json)"
export HOST_HEADER="${HOST_HEADER:-dar-elkhebra.rootk-eg.com}"
export BASE_URL="${BASE_URL:-https://${HOST_HEADER}}"
export ORIGIN_URL="${ORIGIN_URL:-$BASE_URL}"
export SMOKE=1
export RELAX_SMOKE_THRESHOLDS="${RELAX_SMOKE_THRESHOLDS:-1}"
export DEBUG_HTTP="${DEBUG_HTTP:-0}"
k6 run --summary-export /tmp/k6-smoke-summary.json "$(dirname "$0")/dar-elkhebra-real-user-flow.js"
