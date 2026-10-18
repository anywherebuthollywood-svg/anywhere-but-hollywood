#!/bin/sh
# Copy this repo's custom WordPress code into the local DevKinsta site.
# The DevKinsta install stays in place; this repo is the source of truth.
#
#   bin/sync-to-devkinsta.sh            copy the repo into the site
#   bin/sync-to-devkinsta.sh --dry-run  list what differs, copy nothing
#   bin/sync-to-devkinsta.sh --check    copy nothing; exit 1 when the site is stale
#
# Only ~/DevKinsta/public is mounted into the containers, so the repo cannot be
# symlinked into the site -- a symlink that leaves the mount dangles inside PHP.
# Two readers therefore see the site's copy and not this one: WordPress loading
# mu-plugins, and `wp eval-file .../tests/support/*.php`, which is how every PHP
# helper in the Playwright suite runs. Both are copied here, so a site that has
# drifted cannot look in step with the code it is meant to be testing.
set -eu

REPO="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
SITE="${ABH_DEVKINSTA_SITE:-$HOME/DevKinsta/public/anywherebuthollywood}"
THEME="bloggers-magazinely"
MODE="sync"
STALE=""

for arg in "$@"; do
	case "$arg" in
		--dry-run) MODE="dry" ;;
		--check) MODE="check" ;;
		*)
			echo "sync-to-devkinsta: unknown option $arg" >&2
			exit 2
			;;
	esac
done

if [ ! -d "$SITE/wp-content" ]; then
	echo "sync-to-devkinsta: site not found at $SITE" >&2
	echo "Set ABH_DEVKINSTA_SITE to the DevKinsta site folder." >&2
	exit 1
fi

# A directory the site mirrors exactly. --delete is what keeps it that way when
# a file is renamed or dropped here.
copy_tree() {
	report="$(diff -rq "$1" "$2" 2>/dev/null || true)"
	if [ -z "$report" ]; then
		return 0
	fi
	STALE=1
	case "$MODE" in
		dry) printf '%s\n' "$report" ;;
		sync) rsync -a --delete "$1/" "$2/" ;;
	esac
}

# One file the site already carries under the same name.
copy_file() {
	if cmp -s "$1" "$2"; then
		return 0
	fi
	STALE=1
	case "$MODE" in
		dry) echo "would copy: $2" ;;
		sync) rsync -a "$1" "$2" ;;
	esac
}

copy_tree "$REPO/wp-content/mu-plugins/abh" "$SITE/wp-content/mu-plugins/abh"
copy_tree "$REPO/tests/support" "$SITE/tests/support"
copy_file "$REPO/wp-content/mu-plugins/abh-site.php" "$SITE/wp-content/mu-plugins/abh-site.php"
copy_file "$REPO/.gitignore" "$SITE/.gitignore"
for file in functions.php header.php single-movie.php style.css js/custom.js; do
	copy_file "$REPO/wp-content/themes/$THEME/$file" "$SITE/wp-content/themes/$THEME/$file"
done

if [ "$MODE" = "check" ]; then
	if [ -n "$STALE" ]; then
		exit 1
	fi
	exit 0
fi
if [ "$MODE" = "dry" ]; then
	if [ -z "$STALE" ]; then
		echo "sync-to-devkinsta: the site is already in step"
	fi
	exit 0
fi

echo "sync-to-devkinsta: copied custom code to $SITE"
