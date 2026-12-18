#!/usr/bin/env bash
set -euo pipefail

script_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)
launcher="$script_dir/../up.sh"
tmpdir=$(mktemp -d)
trap 'rm -rf -- "$tmpdir"' EXIT

git init -q "$tmpdir/main repo"
git -C "$tmpdir/main repo" -c user.name=Test -c user.email=test@example.com commit -q --allow-empty -m initial
git -C "$tmpdir/main repo" worktree add -q -b test "$tmpdir/linked worktree"
mkdir -p "$tmpdir/linked worktree/.devcontainer" "$tmpdir/bin"
cp "$launcher" "$tmpdir/linked worktree/.devcontainer/up.sh"

cat > "$tmpdir/bin/devcontainer" <<'EOF'
#!/usr/bin/env bash
set -euo pipefail
test "$JAZZFREUNDE_GIT_COMMON_DIR" = "$EXPECTED_COMMON"
case "$JAZZFREUNDE_CONTAINER_NAME" in
  jazzfreunde-linked-worktree-[0-9]*) ;;
  *) echo "Unexpected container name: $JAZZFREUNDE_CONTAINER_NAME" >&2; exit 1 ;;
esac
test "$1" = up
test "$2" = --workspace-folder
test "$3" = "$EXPECTED_WORKSPACE"
test "$4" = --log-level
test "$5" = debug
exit "${DEVCONTAINER_EXIT_CODE:-0}"
EOF
chmod +x "$tmpdir/bin/devcontainer"
export PATH="$tmpdir/bin:$PATH"
export EXPECTED_COMMON="$tmpdir/main repo/.git"
export EXPECTED_WORKSPACE="$tmpdir/linked worktree"

cd /
bash "$EXPECTED_WORKSPACE/.devcontainer/up.sh" --log-level debug
export DEVCONTAINER_EXIT_CODE=37
if bash "$EXPECTED_WORKSPACE/.devcontainer/up.sh" --log-level debug; then
  echo 'Expected the CLI failure to propagate' >&2
  exit 1
else
  status=$?
  test "$status" -eq 37
fi
echo 'Dev container launcher checks passed'
