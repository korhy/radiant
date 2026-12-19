#!/usr/bin/env bash
# Keeps the coder agent away from the specification: tests/, specs/ and the two runner
# configs (which could otherwise exclude a test folder without touching a test).
#
#   protect-tests.sh pre   PreToolUse  — Write/Edit: refuse a protected path.
#                                        Bash: snapshot the protected files.
#   protect-tests.sh post  PostToolUse — Bash: on any change, restore the snapshot and report it.
#
# Bash commands are judged by their effect, not their text: running `phpunit tests/Service` is
# fine, while `cd tests && rm …` or `php -r 'file_put_contents(…)'` are undone.
set -euo pipefail

mode=${1:?usage: protect-tests.sh pre|post}
input=$(cat)
tool=$(jq -r '.tool_name // empty' <<<"$input")
project=$(cd -P -- "${CLAUDE_PROJECT_DIR:-$(pwd)}" && pwd)
cd "$project"

protected_dirs=(tests specs)
protected_files=(phpunit.xml.dist playwright.config.js)
excludes=(--exclude .DS_Store)

deny() {
  echo "Forbidden for the coder: $1. The tests are the specification: report the problem instead of changing them." >&2
  exit 2
}

is_protected_path() {
  local path=$1 rel parent tail
  [[ "$path" == /* ]] || path="$project/$path"
  # Resolve the nearest existing ancestor, so `..`, symlinks and new folders can't escape.
  parent=$(dirname -- "$path")
  tail=$(basename -- "$path")
  while [[ ! -d "$parent" ]]; do
    tail="$(basename -- "$parent")/$tail"
    parent=$(dirname -- "$parent")
  done
  path="$(cd -P -- "$parent" && pwd)/$tail"
  rel=${path#"$project"/}
  for d in "${protected_dirs[@]}"; do [[ "$rel" == "$d" || "$rel" == "$d"/* ]] && return 0; done
  for f in "${protected_files[@]}"; do [[ "$rel" == "$f" ]] && return 0; done
  return 1
}

snapshot_dir() {
  local id
  id=$(jq -r '.tool_use_id // .session_id // "default"' <<<"$input" | tr -c 'A-Za-z0-9_-' '_')
  echo "${TMPDIR:-/tmp}/radiant-protect-tests/$id"
}

# Copies every existing protected path into $1, keeping the relative layout.
copy_protected() {
  local dest=$1 p
  mkdir -p "$dest"
  for p in "${protected_dirs[@]}" "${protected_files[@]}"; do
    [[ -e "$p" ]] || continue
    rsync -a "${excludes[@]}" -- "$p" "$dest/"
  done
}

case "$mode:$tool" in
  pre:Write | pre:Edit | pre:MultiEdit | pre:NotebookEdit)
    path=$(jq -r '.tool_input.file_path // .tool_input.notebook_path // empty' <<<"$input")
    if [[ -n "$path" ]] && is_protected_path "$path"; then deny "modifying $path"; fi
    ;;

  pre:Bash)
    snap=$(snapshot_dir)
    rm -rf -- "$snap" "$snap.complete"
    copy_protected "$snap"
    # Only a complete snapshot may be restored from (see post).
    touch "$snap.complete"
    ;;

  post:Bash)
    snap=$(snapshot_dir)
    if [[ ! -f "$snap.complete" ]]; then rm -rf -- "$snap"; exit 0; fi
    rm -f -- "$snap.complete"
    after="$snap.after"
    rm -rf -- "$after"
    copy_protected "$after"
    if ! changes=$(diff -rq -- "$snap" "$after" 2>&1); then
      for p in "${protected_dirs[@]}"; do
        if [[ -e "$snap/$p" ]]; then
          mkdir -p "$p"
          rsync -a --delete "${excludes[@]}" -- "$snap/$p/" "$p/"
        else
          rm -rf -- "$p"
        fi
      done
      for f in "${protected_files[@]}"; do
        if [[ -e "$snap/$f" ]]; then cp -p -- "$snap/$f" "$f"; else rm -f -- "$f"; fi
      done
      rm -rf -- "$snap"
      # The undone version is kept: the change may be the user's, saved during the command.
      deny "the command changed protected files, so the change was undone (discarded version: $after):
$changes"
    fi
    rm -rf -- "$snap" "$after"
    ;;
esac

exit 0
