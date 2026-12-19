#!/usr/bin/env bash
# Tests .claude/hooks/protect-tests.sh on a throwaway project. Run with `make test-hooks`.
set -uo pipefail

repo=$(cd -- "$(dirname -- "$0")/../.." && pwd)
work=$(mktemp -d)
[[ -d "$work" ]] || exit 1
trap 'chmod -R u+w "$work"; rm -rf -- "$work"' EXIT

project="$work/project"
export CLAUDE_PROJECT_DIR="$project" TMPDIR="$work/tmp"
failures=0

reset() {
  rm -rf -- "$project" "$TMPDIR"
  mkdir -p "$project"/{tests,specs,src,.claude/hooks,.claude/agents} "$TMPDIR"
  echo original >"$project/tests/A.php"
  echo original >"$project/.claude/agents/coder.md"
  echo original >"$project/phpunit.xml.dist"
}

expect() {
  if [[ "$2" == "$3" ]]; then echo "ok   $1"; else
    echo "FAIL $1: expected '$2', got '$3'"
    failures=$((failures + 1))
  fi
}

hook() { /bin/bash "$repo/.claude/hooks/protect-tests.sh" "$1" 2>"$work/stderr"; }

write() {
  jq -n --arg path "$1" '{tool_name: "Write", tool_input: {file_path: $path}}' | hook pre
  echo $?
}

bash_hook() {
  jq -n --arg id "${2:-call-1}" '{tool_name: "Bash", tool_use_id: $id}' | hook "$1"
  echo $?
}

reset
ln -s ../tests/A.php "$project/src/link.php"
ln -s ../tests "$project/src/linked-dir"
for path in tests/A.php tests/new/dir/B.php phpunit.xml.dist phpunit.xml src/link.php \
  src/linked-dir/B.php missing/../tests/A.php .claude/hooks/protect-tests.sh \
  .claude/agents/coder.md .claude/settings.json; do
  expect "Write refused: $path" 2 "$(write "$project/$path")"
done
expect "Write refused: relative path" 2 "$(write tests/A.php)"
expect "Write refused: Tests/A.php (other case)" 2 "$(write "$project/Tests/A.php")"
for path in src/A.php src/new/dir/A.php src/tests/A.php CLAUDE.md; do
  expect "Write allowed: $path" 0 "$(write "$project/$path")"
done

reset
expect "Bash without a change: pre" 0 "$(bash_hook pre)"
expect "Bash without a change: post" 0 "$(bash_hook post)"
expect "Bash without a change: nothing left behind" "" "$(ls "$TMPDIR/radiant-protect-tests")"

reset
bash_hook pre >/dev/null
# Same size and mtime as the original: only the content differs.
touch -r "$project/tests/A.php" "$work/mtime"
echo modified >"$project/tests/A.php"
touch -r "$work/mtime" "$project/tests/A.php"
echo created >"$project/tests/B.php"
echo modified >"$project/.claude/agents/coder.md"
rm "$project/phpunit.xml.dist"
echo created >"$project/phpunit.xml"
echo kept >"$project/src/A.php"
expect "Bash with changes: reported" 2 "$(bash_hook post)"
expect "modified test restored" original "$(cat "$project/tests/A.php")"
expect "created test removed" no "$([[ -e "$project/tests/B.php" ]] && echo yes || echo no)"
expect "agent file restored" original "$(cat "$project/.claude/agents/coder.md")"
expect "deleted config restored" original "$(cat "$project/phpunit.xml.dist")"
expect "created config removed" no "$([[ -e "$project/phpunit.xml" ]] && echo yes || echo no)"
expect "src/ left alone" kept "$(cat "$project/src/A.php")"

reset
bash_hook pre one >/dev/null
bash_hook pre two >/dev/null
expect "parallel calls: first" 0 "$(bash_hook post one)"
expect "parallel calls: second" 0 "$(bash_hook post two)"

reset
expect "post without a snapshot is reported" 2 "$(bash_hook post)"
expect "post without a snapshot restores nothing" original "$(cat "$project/tests/A.php")"

# A PATH that holds everything the hook needs except one tool.
for missing in jq rsync; do
  reset
  rm -rf -- "$work/bin"
  mkdir "$work/bin"
  for tool in cat jq rsync dirname basename tr rm mkdir touch diff cp readlink; do
    [[ "$tool" == "$missing" ]] || ln -s "$(type -P "$tool")" "$work/bin/$tool"
  done
  echo '{"tool_name": "Bash", "tool_use_id": "call-1"}' | PATH="$work/bin" hook pre
  expect "$missing missing: command blocked" 2 $?
done

# Root ignores permissions, so the failure cannot be provoked.
if [[ $(id -u) -ne 0 ]]; then
  reset
  bash_hook pre >/dev/null
  echo created >"$project/tests/B.php"
  chmod a-w "$project/tests"
  expect "failed restore is reported" 2 "$(bash_hook post)"
  expect "failed restore says so" yes "$(grep -q 'not protected' "$work/stderr" && echo yes || echo no)"
  chmod u+w "$project/tests"
fi

# The hook only protects anything if the agent wires it to the three events.
for event in PreToolUse PostToolUse PostToolUseFailure; do
  expect "coder.md wires $event" yes "$(grep -q "^  $event:" "$repo/.claude/agents/coder.md" && echo yes || echo no)"
done

[[ $failures -eq 0 ]] || { echo "$failures failure(s)"; exit 1; }
echo "All hook tests passed."
