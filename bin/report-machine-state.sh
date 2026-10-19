#!/bin/sh
# Print everything about this checkout that matters when another machine holds
# work this one cannot see.
#
#   bin/report-machine-state.sh
#
# Two machines deploy to the same site, and one of them can hold work that no
# commit has: the visitor-facing source list under a writeup lived in a working
# tree for two days, went to the server, and reached no branch. This prints the
# branch, the commits no remote has, the files that are modified or untracked,
# the stashes, and a hash for each file the deployed site is running, so two
# checkouts can be compared by something stronger than a description. Run it on
# the machine that is not this one and paste the output.
#
# It reads only. Nothing here changes the checkout, and it needs no credentials.
# Exits 1 when there is uncommitted work or an unpushed commit, the two states
# that make a machine hard to reconcile.
set -u

REPO="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
cd "$REPO" || exit 1

if command -v md5sum > /dev/null 2>&1; then
	hash_file() { md5sum "$1" | awk '{print $1}'; }
	hash_stdin() { md5sum | awk '{print $1}'; }
else
	hash_file() { md5 -q "$1"; }
	hash_stdin() { md5 -q; }
fi

echo "host      $(hostname)"
echo "repo      $REPO"
echo "date      $(date -u '+%Y-%m-%d %H:%M UTC')"
echo "branch    $(git rev-parse --abbrev-ref HEAD) at $(git rev-parse --short HEAD)"
echo "subject   $(git log -1 --format=%s)"

upstream="$(git rev-parse --abbrev-ref --symbolic-full-name '@{u}' 2>/dev/null)"
if [ -n "$upstream" ]; then
	set -- $(git rev-list --left-right --count "$upstream...HEAD")
	echo "upstream  $upstream ($1 to pull, $2 unpushed)"
else
	echo "upstream  none: this branch has never been pushed"
fi

echo
echo "commits no remote has:"
unpushed="$(git log --oneline --branches --not --remotes --max-count=20)"
if [ -z "$unpushed" ]; then
	echo "  (none)"
else
	echo "$unpushed" | sed 's/^/  /'
fi

echo
echo "uncommitted:"
dirty="$(git status --porcelain)"
if [ -z "$dirty" ]; then
	echo "  (clean)"
else
	count="$(printf '%s\n' "$dirty" | wc -l | tr -d ' ')"
	printf '%s\n' "$dirty" | head -40 | sed 's/^/  /'
	if [ "$count" -gt 40 ]; then
		echo "  ... $count entries, first 40 shown"
	fi
fi

echo
echo "stashes:"
stashes="$(git stash list)"
if [ -z "$stashes" ]; then
	echo "  (none)"
else
	echo "$stashes" | sed 's/^/  /'
fi

# The three files the deployed site runs that no commit contains. Their hashes
# are the point of this script: they can be compared with the server's, or with
# the snapshot branch that holds the server's bytes.
SNAPSHOT="origin/live-snapshot-2026-10-18"
echo
echo "files Live runs that no commit here holds:"
for f in wp-content/mu-plugins/abh/claude-draft.php \
         wp-content/mu-plugins/abh/dark-mode.css \
         wp-content/mu-plugins/abh/movie-page.php; do
	name="$(basename "$f")"
	if [ ! -f "$f" ]; then
		echo "  (missing)  $name"
		continue
	fi
	sum="$(hash_file "$f")"
	note=""
	if git rev-parse --verify --quiet "$SNAPSHOT" > /dev/null 2>&1; then
		if [ "$sum" = "$(git cat-file -p "$SNAPSHOT:$f" 2>/dev/null | hash_stdin)" ]; then
			note="  matches the snapshot of Live"
		else
			note="  DIFFERS from the snapshot of Live"
		fi
	fi
	printf '  %s  %s%s\n' "$sum" "$name" "$note"
done

echo
echo "does the checkout publish the sources list?"
if grep -q 'function abh_writeup_sources_published_html' \
	wp-content/mu-plugins/abh/claude-draft.php 2>/dev/null; then
	echo "  yes -- this machine has the visitor-facing half"
else
	echo "  no -- this machine has the staff-facing half only"
fi

[ -z "$dirty" ] && [ -z "$unpushed" ] && exit 0
exit 1
