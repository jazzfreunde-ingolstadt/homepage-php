#!/usr/bin/env bash
set -euo pipefail

workspace=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)
COMMON_GIT_DIR=$(git -C "$workspace" rev-parse --path-format=absolute --git-common-dir)
workspace_name=$(printf '%s' "${workspace##*/}" | LC_ALL=C tr -c 'A-Za-z0-9_.-' '-')
workspace_checksum=$(printf '%s' "$workspace" | cksum)
export JAZZFREUNDE_GIT_COMMON_DIR="$COMMON_GIT_DIR"
export JAZZFREUNDE_CONTAINER_NAME="jazzfreunde-${workspace_name}-${workspace_checksum%% *}"

if ! command -v devcontainer >/dev/null 2>&1; then
  echo 'Dev Containers CLI not found. See the installation instructions in README.md.' >&2
  exit 1
fi

exec devcontainer up --workspace-folder "$workspace" "$@"
