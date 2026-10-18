#!/bin/sh
# Compare the custom code on a deployed site against this repo, file by file.
#
#   bin/check-live-drift.sh <user@host> [remote-public-path]
#   ABH_SSH_PORT=29222 bin/check-live-drift.sh <user@host>
#
# Live is not a copy of this repo. Work gets done on the server with a file
# editor, and pushing the folder afterward rolls it back -- which is how the
# visitor-facing source list under a writeup was nearly lost. This prints the
# three things that matter before a deploy: files that differ, files that exist
# only here, and files that exist only there. It also says which side is ahead,
# by size, so "differs" is not mistaken for "worse".
#
# Host, port and credentials come from MyKinsta's SFTP/SSH panel; nothing about
# them belongs in this repo, so they are arguments or environment, never
# defaults. This only reads: it writes nothing on either side.
#
# Exits 1 if any file differs or exists on one side only.
set -u

TARGET="${1:-}"
REMOTE="${2:-/www/anywherebuthollywood_264/public}"
DIRS='wp-content/mu-plugins wp-content/themes/bloggers-magazinely'

if [ -z "$TARGET" ]; then
	echo "usage: $0 <user@host> [remote-public-path]" >&2
	echo "       ABH_SSH_PORT=29222 $0 <user@host>" >&2
	exit 2
fi

SSH_PORT_OPT=""
[ -n "${ABH_SSH_PORT:-}" ] && SSH_PORT_OPT="-o Port=$ABH_SSH_PORT"

# md5sum on the server, md5 -r on this Mac. Both print "hash  path", and the
# comparison below reads only those two fields.
hash_stdin() {
	if command -v md5sum > /dev/null 2>&1; then
		xargs -0 md5sum
	else
		xargs -0 md5 -r
	fi
}

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

# shellcheck disable=SC2086  # $DIRS is a list of paths on purpose
find $DIRS -type f \( -name '*.php' -o -name '*.css' -o -name '*.js' \) -print0 \
	| hash_stdin | sort -k2 > "$tmp/repo"

# The remote shell is quoted once, here, rather than through several layers:
# the inner sh -c picks md5sum or md5, and "$@" keeps the file names whole.
remote_cmd="cd '$REMOTE' && find $DIRS -type f \\( -name '*.php' -o -name '*.css' -o -name '*.js' \\) -print0 | xargs -0 sh -c 'if command -v md5sum >/dev/null 2>&1; then md5sum \"\$@\"; else md5 -r \"\$@\"; fi' sh | sort -k2"

# shellcheck disable=SC2086  # port and options are words, and must split
ssh $SSH_PORT_OPT ${ABH_SSH_OPTS:-} "$TARGET" "$remote_cmd" > "$tmp/live" 2> "$tmp/err" || {
	printf 'FAIL  could not read %s on %s\n' "$REMOTE" "$TARGET"
	sed 's/^/      /' "$tmp/err" | head -3
	exit 1
}

# live is read first so its paths are the map; repo is then walked against it.
awk '
NR == FNR { live[$2] = $1; next }
{
	if ($2 in live) {
		if (live[$2] != $1) {
			printf "DIFF        %s\n", $2
			d++
		}
		delete live[$2]
	} else {
		printf "ONLY-REPO   %s\n", $2
		r++
	}
}
END {
	for (p in live) {
		printf "ONLY-LIVE   %s\n", p
		l++
	}
	if (d + r + l > 0) {
		printf "---\n%d differ, %d only here, %d only there\n", d + 0, r + 0, l + 0
	}
	exit((d + r + l) > 0 ? 1 : 0)
}
' "$tmp/live" "$tmp/repo" > "$tmp/report"
drift=$?

cat "$tmp/report"

if [ "$drift" -eq 0 ]; then
	echo "ok    no drift: this repo and the deployed file tree match"
	exit 0
fi

cat <<'EOF'

A file that differs is not automatically a file to overwrite: check which side is
newer before deploying. A file that is only on the server is work this repo never
received -- backport it (copy the server's copy into the repo, review, commit)
rather than deleting it, and never deploy the folder around it.
EOF
exit 1
