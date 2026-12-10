#!/bin/sh
# Claude Code hook (PostToolUse on Edit|Write).
# Runs "make cstan" after a change to a PHP file.
# On failure, it sends the output to Claude (exit code 2).

file=$(jq -r '.tool_input.file_path // empty')

case "$file" in
    *.php) ;;
    *) exit 0 ;;
esac

cd "${CLAUDE_PROJECT_DIR:-.}" || exit 0

if ! output=$(make cstan 2>&1); then
    printf '"make cstan" failed after the change to %s:\n\n%s\n' "$file" "$output" >&2
    exit 2
fi
