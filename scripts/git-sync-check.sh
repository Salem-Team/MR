#!/usr/bin/env bash
# Compare local HEAD with origin/main; detect dirty working tree.
# Usage: bash scripts/git-sync-check.sh
# Exit 0 only when clean and synced (production parity gate).
set -euo pipefail
cd "$(dirname "$0")/.."

if ! git rev-parse --is-inside-work-tree &>/dev/null; then
  echo "::error::Not a git repository"
  exit 1
fi

if [[ -n "$(git status --porcelain 2>/dev/null)" ]]; then
  echo "::error::Working tree is dirty — commit or stash before claiming parity with origin"
  git status -s
  exit 1
fi

git fetch origin main --quiet 2>/dev/null || git fetch origin main

LOCAL=$(git rev-parse HEAD)
REMOTE=$(git rev-parse origin/main)

if [[ "$LOCAL" != "$REMOTE" ]]; then
  echo "::error::Local HEAD $LOCAL != origin/main $REMOTE — push or pull to align"
  exit 1
fi

echo "OK: clean tree; HEAD matches origin/main ($LOCAL)"
