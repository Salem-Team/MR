#!/usr/bin/env bash
# Remove self-hosted runner (rollback migration).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
source "${SCRIPT_DIR}/labels.env"

RUNNER_USER="${RUNNER_USER:-github-runner}"
RUNNER_WORK_DIR="${RUNNER_WORK_DIR:-/var/lib/github-actions-runner}"

[[ "$(id -u)" -eq 0 ]] || { echo "Run as root"; exit 1; }

if [[ -d "${RUNNER_WORK_DIR}/actions-runner" ]]; then
  cd "${RUNNER_WORK_DIR}/actions-runner"
  ./svc.sh stop 2>/dev/null || true
  ./svc.sh uninstall 2>/dev/null || true
  sudo -u "${RUNNER_USER}" ./config.sh remove --token "${RUNNER_REMOVE_TOKEN:?Set RUNNER_REMOVE_TOKEN}" 2>/dev/null || true
fi

rm -f /etc/sudoers.d/github-runner-deploy
echo "Runner removed. Re-enable GitHub-hosted ubuntu-latest in workflows if rolling back."
