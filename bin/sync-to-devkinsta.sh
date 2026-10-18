#!/bin/sh
# Copy this repo's custom WordPress code into the local DevKinsta site.
# The DevKinsta install stays in place; this repo is the source of truth.
set -eu

REPO="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
SITE="${ABH_DEVKINSTA_SITE:-$HOME/DevKinsta/public/anywherebuthollywood}"
THEME="bloggers-magazinely"
DRY_RUN=""

if [ "${1:-}" = "--dry-run" ]; then
	DRY_RUN="--dry-run"
fi

if [ ! -d "$SITE/wp-content" ]; then
	echo "sync-to-devkinsta: site not found at $SITE" >&2
	echo "Set ABH_DEVKINSTA_SITE to the DevKinsta site folder." >&2
	exit 1
fi

rsync -a $DRY_RUN --delete "$REPO/wp-content/mu-plugins/abh/" "$SITE/wp-content/mu-plugins/abh/"
rsync -a $DRY_RUN "$REPO/wp-content/mu-plugins/abh-site.php" "$SITE/wp-content/mu-plugins/abh-site.php"
rsync -a $DRY_RUN "$REPO/.gitignore" "$SITE/.gitignore"
rsync -a $DRY_RUN "$REPO/wp-content/themes/$THEME/functions.php" "$REPO/wp-content/themes/$THEME/header.php" "$REPO/wp-content/themes/$THEME/single-movie.php" "$REPO/wp-content/themes/$THEME/style.css" "$SITE/wp-content/themes/$THEME/"
rsync -a $DRY_RUN "$REPO/wp-content/themes/$THEME/js/custom.js" "$SITE/wp-content/themes/$THEME/js/custom.js"

echo "sync-to-devkinsta: copied custom code to $SITE"
