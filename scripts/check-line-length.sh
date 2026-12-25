#!/usr/bin/env bash
# Fails when this branch adds a line longer than MAX_LINE (default 120) characters to a code file.
# Only added lines count, so long lines that are already on main don't block anything.
#
#   scripts/check-line-length.sh            # compare with origin/main
#   scripts/check-line-length.sh some-ref   # compare with another branch or commit
#
# The formatters don't wrap long strings (Pint has no line-length rule; Prettier won't split a Tailwind class
# list), so this is the only check. Split a long class list into a :class array instead.
set -euo pipefail

base="${1:-origin/main}"
max="${MAX_LINE:-120}"

if ! git rev-parse --verify --quiet "$base^{commit}" >/dev/null; then
    echo "check-line-length: '$base' not found; fetch it first (git fetch origin main)." >&2
    exit 2
fi

from="$(git merge-base "$base" HEAD)"

# Added lines with their file and line number, from the diff of the branch (and uncommitted work) against the base.
long="$(git diff --no-color --unified=0 "$from" -- \
        '*.php' '*.ts' '*.js' '*.vue' '*.css' \
        ':!resources/js/actions/**' ':!resources/js/routes/**' ':!resources/js/wayfinder/**' ':!public/**' |
    perl -CSD -Mutf8 -ne '
        BEGIN { $max = shift @ARGV }
        if (/^\+\+\+ b\/(.*)$/) { $file = $1; next }
        if (/^@@ -\S+ \+(\d+)/) { $line = $1; next }
        if (/^\+(.*)$/) {
            printf "%s:%d: %d characters\n", $file, $line, length($1) if length($1) > $max;
            $line++;
        }
    ' "$max")"

if [ -n "$long" ]; then
    echo "Lines over $max characters added since $base:"
    echo "$long"
    exit 1
fi
echo "No added line is over $max characters."
