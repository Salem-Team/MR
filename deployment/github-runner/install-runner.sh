#!/usr/bin/env bash
# Install GitHub Actions self-hosted runner on production VPS.
# Does NOT deploy application code. Does NOT modify customer data.
#
# Usage (as root on VPS):
#   RUNNER_TOKEN='<registration-token-from-github>' \
#   bash deployment/github-runner/install-runner.sh
#
# Get token: GitHub → Settings → Actions → Runners → New self-hosted runner
# Or API: POST /repos/{owner}/{repo}/actions/runners/registration-token
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=labels.env
source "${SCRIPT_DIR}/labels.env"

REPO_URL="${RUNNER_REPO_URL:-https://github.com/Salem-Team/dar-elkhebra}"
RUNNER_USER="${RUNNER_USER:-github-runner}"
RUNNER_VERSION="${RUNNER_VERSION:-2.322.0}"
ARCH="${RUNNER_ARCH:-x64}"

log() { echo "[install-runner] $*"; }
die() { echo "[install-runner] ERROR: $*" >&2; exit 1; }

[[ "$(id -u)" -eq 0 ]] || die "Run as root"
[[ -n "${RUNNER_TOKEN:-}" ]] || die "Set RUNNER_TOKEN (GitHub registration token, expires in 1 hour)"

bash "${SCRIPT_DIR}/verify-prerequisites.sh"

log "Creating system user: ${RUNNER_USER}"
if ! id "${RUNNER_USER}" &>/dev/null; then
  useradd --system --create-home --home-dir "/home/${RUNNER_USER}" --shell /bin/bash "${RUNNER_USER}"
fi

mkdir -p "${RUNNER_WORK_DIR}"
chown "${RUNNER_USER}:${RUNNER_USER}" "${RUNNER_WORK_DIR}"

# Deploy tree access (read/write for atomic releases + backups)
usermod -aG www-data "${RUNNER_USER}" 2>/dev/null || true
getent group staff >/dev/null && usermod -aG staff "${RUNNER_USER}" 2>/dev/null || true
getent group docker >/dev/null && usermod -aG docker "${RUNNER_USER}" 2>/dev/null || true

log "Downloading actions-runner v${RUNNER_VERSION} (${ARCH})"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
curl -fsSL -o "${tmp}/runner.tgz" \
  "https://github.com/actions/runner/releases/download/v${RUNNER_VERSION}/actions-runner-linux-${ARCH}-${RUNNER_VERSION}.tar.gz"

rm -rf "${RUNNER_WORK_DIR}/actions-runner"
mkdir -p "${RUNNER_WORK_DIR}/actions-runner"
tar -xzf "${tmp}/runner.tgz" -C "${RUNNER_WORK_DIR}/actions-runner"
chown -R "${RUNNER_USER}:${RUNNER_USER}" "${RUNNER_WORK_DIR}/actions-runner"

log "Configuring runner (labels: ${RUNNER_LABELS})"
sudo -u "${RUNNER_USER}" bash -c "
  cd '${RUNNER_WORK_DIR}/actions-runner'
  ./config.sh --unattended \
    --url '${REPO_URL}' \
    --token '${RUNNER_TOKEN}' \
    --name '${RUNNER_NAME}' \
    --labels '${RUNNER_LABELS}' \
    --work '_work' \
    --replace
"

log "Installing systemd service"
cd "${RUNNER_WORK_DIR}/actions-runner"
./svc.sh install "${RUNNER_USER}"
./svc.sh start

log "Runner installed. Verify in GitHub → Settings → Actions → Runners"
log "Next: set repo variable RUNNER_MIGRATION_IN_PROGRESS=true, push workflow changes, run runner-healthcheck workflow"
