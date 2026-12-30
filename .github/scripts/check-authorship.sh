#!/usr/bin/env bash
# Fails when a commit since the given one was written by, or credits, an AI tool.
#
# Usage: check-authorship.sh <base-commit>
set -euo pipefail

COMMITS=$(git rev-list "$1..HEAD")
FOUND=0
for COMMIT in $COMMITS; do
    if git show -s --format='Author: %an <%ae>%nCommitter: %cn <%ce>%n%B' "$COMMIT" \
        | grep -iE '^(author|committer|co-authored-by):.*(claude|anthropic)|^claude-session:|generated with.*claude'; then
        echo "  ^ in $(git show -s --format='%h %s' "$COMMIT")"
        FOUND=1
    fi
done

if [[ "$FOUND" == 1 ]]; then
    echo "Remove these lines, or set yourself as the author, then push again." >&2
    exit 1
fi
echo "No AI attribution found."
