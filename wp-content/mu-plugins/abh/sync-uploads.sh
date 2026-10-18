#!/bin/sh
# Copy WordPress uploads from the DevKinsta PHP container onto the Mac folder
# that Kinsta/DevKinsta pushes from. Docker writes often never land on disk.
set -e

CONTAINER="${ABH_FPM_CONTAINER:-devkinsta_fpm}"
SITE="${ABH_DEVKINSTA_SITE:-$HOME/DevKinsta/public/anywherebuthollywood}"
HOST_WP_CONTENT="$SITE/wp-content"
REMOTE_WP_CONTENT="/www/kinsta/public/$(basename "$SITE")/wp-content"

if ! command -v docker >/dev/null 2>&1; then
	echo "sync-uploads: docker not found; skipped."
	exit 0
fi
if ! docker info >/dev/null 2>&1; then
	echo "sync-uploads: Docker is not running; skipped."
	exit 0
fi
if ! docker inspect "$CONTAINER" >/dev/null 2>&1; then
	echo "sync-uploads: container $CONTAINER not found; skipped."
	exit 0
fi
if [ ! -d "$HOST_WP_CONTENT" ]; then
	echo "sync-uploads: site not found at $SITE; set ABH_DEVKINSTA_SITE." >&2
	exit 1
fi

echo "sync-uploads: copying container uploads onto the Mac..."
docker exec "$CONTAINER" tar -C "$REMOTE_WP_CONTENT" -cf - uploads \
	| tar -C "$HOST_WP_CONTENT" -xf -
echo "sync-uploads: done."
