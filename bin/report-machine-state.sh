#!/bin/sh
# Print everything about this checkout that matters when another machine holds
# work this one cannot see.
#
#   bin/report-machine-state.sh
#
# Two machines deploy to the same site, and one of them can hold work this one
# cannot see. The visitor-facing source list under a writeup did exactly that on
# 18 October: five commits, merged into one machine's local main, never pushed,
# deployed from there. Nothing was lost, but for two days the only copies were
# that machine and the server, and `git fetch` could not have found it. This
# prints the branch, the commits and branches no remote has, the files that are
# modified or untracked, the stashes, and each of the three files the work lives
# in three ways -- working tree, HEAD, and the server's bytes -- so two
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
echo "branches with no copy on origin:"
orphans=""
for b in $(git for-each-ref --format='%(refname:short)' refs/heads); do
	if ! git rev-parse --verify --quiet "refs/remotes/origin/$b" > /dev/null 2>&1; then
		orphans="$orphans  $b
"
	fi
done
if [ -z "$orphans" ]; then
	echo "  (none)"
else
	printf '%s' "$orphans"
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

# The three files the sources work lives in, reported three ways, because the
# question is not "is this file here" but "does a commit hold the bytes the
# server runs". The working tree is what a folder deploy would send, HEAD is what
# a push would carry, and the snapshot branch holds the server's bytes. A machine
# whose HEAD matches the server is reconciled even if it never pushed; a machine
# whose working tree matches and whose HEAD does not is the 18 October failure.
SNAPSHOT="origin/live-snapshot-2026-10-18"
echo
echo "the three files the published sources live in:"
for f in wp-content/mu-plugins/abh/claude-draft.php \
         wp-content/mu-plugins/abh/dark-mode.css \
         wp-content/mu-plugins/abh/movie-page.php; do
	name="$(basename "$f")"
	if [ -f "$f" ]; then
		work="$(hash_file "$f")"
	else
		work="(absent)"
	fi
	if head_sum="$(git cat-file -p "HEAD:$f" 2>/dev/null | hash_stdin)" && [ -n "$head_sum" ]; then
		:
	else
		head_sum="(not in HEAD)"
	fi
	live="(no snapshot ref)"
	if git rev-parse --verify --quiet "$SNAPSHOT" > /dev/null 2>&1; then
		live="$(git cat-file -p "$SNAPSHOT:$f" 2>/dev/null | hash_stdin)"
	fi

	if [ "$work" = "$live" ] && [ "$head_sum" = "$live" ]; then
		verdict="worktree, HEAD and Live agree -- nothing to reconcile"
	elif [ "$head_sum" = "$live" ]; then
		verdict="a commit here holds Live's bytes; the working tree is newer work"
	elif [ "$work" = "$live" ]; then
		verdict="ONLY THE WORKING TREE matches Live -- no commit here holds it"
	elif [ "$work" = "$head_sum" ]; then
		verdict="commit and working tree agree, and differ from Live: one side is ahead"
	else
		verdict="three different versions -- settle this file by hand"
	fi

	echo "  $name"
	printf '    worktree %s\n' "$work"
	printf '    HEAD     %s\n' "$head_sum"
	printf '    Live     %s\n' "$live"
	printf '    %s\n' "$verdict"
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
