#!/usr/bin/env bash
# Help center refresh check (see AGENTS.md, "Help center").
#
# Lists the PRs merged into `preview` after the PR named in AGENTS.md
# ("Help docs last refreshed: PR #N") and says whether a refresh is due:
# every 10 updates during preview (the threshold line in AGENTS.md), and
# every update once the site is live (threshold 1).
#
# Needs the GitHub CLI signed in with read access to the repo. Exit status:
# 0 = no refresh due, 3 = a refresh is due, 1 = could not check.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
agents="$root/AGENTS.md"
repo="${TYLILO_REPO:-tylilo-llc/tylilo.com}"

last="$(grep -oE 'Help docs last refreshed: PR #[0-9]+' "$agents" | grep -oE '[0-9]+$' || true)"
threshold="$(grep -oE 'Help refresh threshold: [0-9]+' "$agents" | grep -oE '[0-9]+$' || true)"
if [ -z "$last" ] || [ -z "$threshold" ]; then
  echo "AGENTS.md is missing the 'Help refresh threshold' or 'Help docs last refreshed' line." >&2
  exit 1
fi
if ! command -v gh >/dev/null 2>&1; then
  echo "The GitHub CLI (gh) is not installed." >&2
  exit 1
fi

rows="$(gh pr list --repo "$repo" --base preview --state merged --limit 300 \
  --json number,title,mergedAt \
  --jq "[.[] | select(.number > ${last})] | sort_by(.number) | .[] | \"#\\(.number)\\t\\(.mergedAt)\\t\\(.title)\"")"

count=0
if [ -n "$rows" ]; then
  count="$(printf '%s\n' "$rows" | grep -c .)"
fi

echo "Help docs last refreshed in PR #${last}. Threshold: ${threshold} update(s)."
if [ "$count" -gt 0 ]; then
  echo "Merged into preview since then (${count}; do not count PRs that only change tests, docs, CI, or the help refresh):"
  printf '%s\n' "$rows" | sed 's/^/  /'
else
  echo "No PRs merged into preview since then."
fi

if [ "$count" -ge "$threshold" ]; then
  echo "REFRESH DUE: ${count} update(s) since the last refresh. Follow AGENTS.md > Help center > Refreshing the help docs."
  exit 3
fi
echo "No refresh due yet (${count} of ${threshold})."
