#!/usr/bin/env bash
# Warns, never fails, when a branch changes code that docs/ARCHITECTURE.md describes but leaves the doc alone.
# The rule is in docs/WORKFLOW.md ("Docs that follow the code"). Many such changes need no doc update, so this
# only reminds: in CI it adds a warning to the pull request; locally it prints the list.
#
# Usage: scripts/architecture-docs-check.sh [base]    (base defaults to origin/main)
set -euo pipefail

base="${1:-origin/main}"
changed=$(git diff --name-only "$base"...HEAD)

if grep -qx 'docs/ARCHITECTURE.md' <<<"$changed"; then
    echo "docs/ARCHITECTURE.md is updated on this branch."
    exit 0
fi

# Queued jobs, schedule and routes, states, MCP tools, outside services, tables.
watched='^(app/Jobs/|app/Enums/|app/Mcp/|app/Discovery/Boards/|app/Mail/|database/migrations/|routes/)'
hits=$(grep -E "$watched" <<<"$changed" || true)

# A new folder under app/ changes the "where things live" map.
added=$(git diff --name-only --diff-filter=A "$base"...HEAD -- app)
for dir in $(awk -F/ 'NF > 2 { print $1 "/" $2 }' <<<"$added" | sort -u); do
    if [ -z "$(git ls-tree -d "$base" "$dir")" ]; then
        hits+=$'\n'"$dir/ (new folder)"
    fi
done
hits=$(sed '/^$/d' <<<"$hits")

if [ -z "$hits" ]; then
    echo "Nothing here that docs/ARCHITECTURE.md describes."
    exit 0
fi

message="These changes may need docs/ARCHITECTURE.md updated."
message+=" If not, say why in the pull request (see docs/WORKFLOW.md)."
echo "$message"
echo "$hits" | sed 's/^/  /'

if [ -n "${GITHUB_ACTIONS:-}" ]; then
    echo "::warning title=docs/ARCHITECTURE.md not updated::$message Files: $(paste -sd ' ' <<<"$hits")"
    {
        echo "### docs/ARCHITECTURE.md not updated"
        echo
        echo "$message"
        echo
        echo "$hits" | sed 's/^/- `/; s/$/`/'
    } >>"$GITHUB_STEP_SUMMARY"
fi
