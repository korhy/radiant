#!/usr/bin/env bash
# Keeps the coder agent away from the specification: tests/, specs/ and the runner configs
# (which could otherwise exclude a test folder without touching a test), and away from this guard.
#
#   protect-tests.sh pre   PreToolUse  — Write/Edit: refuse a protected path.
#                                        Bash: snapshot the protected files.
#   protect-tests.sh post  PostToolUse and PostToolUseFailure — Bash: on any change, restore the
#                                        snapshot and report it. Both events are needed:
#                                        PostToolUse does not fire when the command fails.
#
# Bash commands are judged by their effect, not their text: running `phpunit tests/Service` is
# fine, while `cd tests && rm …` or `php -r 'file_put_contents(…)'` are undone.
#
# Tested by tests/hooks/protect-tests.sh (`make test-hooks`).
set -euo pipefail

# Claude Code only blocks on exit code 2: any other failure would let the command through.
on_exit() {
  local status=$?
  if [[ $status -ne 0 && $status -ne 2 ]]; then
    echo "protect-tests.sh ${mode:-} failed (exit $status): tests/ and specs/ are not protected. Stop and report it.${snap:+ Snapshot: $snap}" >&2
    exit 2
  fi
}
trap on_exit EXIT

mode=${1:?usage: protect-tests.sh pre|post}
input=$(cat)
tool=$(jq -r '.tool_name // empty' <<<"$input")
project=$(cd -P -- "${CLAUDE_PROJECT_DIR:-$(pwd)}" && pwd)
cd "$project"

protected_dirs=(tests specs .claude/hooks .claude/agents)
protected_files=(phpunit.xml phpunit.xml.dist playwright.config.js)
# Not in the snapshot: Claude Code writes these itself when the user grants a permission.
write_protected_files=(.claude/settings.json .claude/settings.local.json)
excludes=(--exclude .DS_Store)

deny() {
  echo "Forbidden for the coder: $1. The tests are the specification: report the problem instead of changing them." >&2
  exit 2
}

# Prints the real location of $1: symlinks are followed, including the last component, and the
# folders that do not exist yet are kept as is.
resolve() {
  local path=$1 parent tail hops=0
  while :; do
    parent=$(dirname -- "$path")
    tail=$(basename -- "$path")
    while [[ ! -d "$parent" ]]; do
      tail="$(basename -- "$parent")/$tail"
      parent=$(dirname -- "$parent")
    done
    parent=$(cd -P -- "$parent" && pwd) || return 1
    path="${parent%/}/$tail"
    [[ -L "$path" ]] || break
    hops=$((hops + 1))
    [[ $hops -le 20 ]] || return 1
    tail=$(readlink "$path") || return 1
    if [[ "$tail" == /* ]]; then path=$tail; else path="$parent/$tail"; fi
  done
  printf '%s\n' "$path"
}

# Compared in lower case: macOS opens tests/A.php when asked for Tests/A.php.
lower() { tr '[:upper:]' '[:lower:]' <<<"$1"; }

is_protected_path() {
  local rel=$1 p
  for p in "${protected_dirs[@]}"; do [[ "$rel" == "$p" || "$rel" == "$p"/* ]] && return 0; done
  for p in "${protected_files[@]}" "${write_protected_files[@]}"; do [[ "$rel" == "$p" ]] && return 0; done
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
    mkdir -p "$dest/$(dirname -- "$p")"
    rsync -a "${excludes[@]}" -- "$p" "$dest/$(dirname -- "$p")/"
  done
}

case "$mode:$tool" in
  pre:Write | pre:Edit | pre:MultiEdit | pre:NotebookEdit)
    path=$(jq -r '.tool_input.file_path // .tool_input.notebook_path // empty' <<<"$input")
    [[ -n "$path" ]] || exit 0
    [[ "$path" == /* ]] || path="$project/$path"
    # `a/../b` means different files depending on whether `a` is a symlink, so it is not guessed.
    if [[ "$path/" == */../* ]]; then deny "a path containing '..' ($path); use the direct path"; fi
    real=$(resolve "$path")
    real=$(lower "$real")
    root=$(lower "$project")
    if [[ "$real/" == */../* ]] || is_protected_path "${real#"$root"/}"; then deny "modifying $path"; fi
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
    if [[ ! -f "$snap.complete" ]]; then
      rm -rf -- "$snap"
      echo "protect-tests.sh: no snapshot for this command, so changes to tests/ and specs/ could not be checked. Stop and report it." >&2
      exit 2
    fi
    rm -f -- "$snap.complete"
    after="$snap.after"
    rm -rf -- "$after"
    copy_protected "$after"
    if ! changes=$(diff -rq -- "$snap" "$after" 2>&1); then
      for p in "${protected_dirs[@]}"; do
        if [[ -e "$snap/$p" ]]; then
          mkdir -p "$p"
          # --checksum: by default rsync skips a file whose size and mtime are unchanged.
          rsync -a --checksum --delete "${excludes[@]}" -- "$snap/$p/" "$p/"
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
