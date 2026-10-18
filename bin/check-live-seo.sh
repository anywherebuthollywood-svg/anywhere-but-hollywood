#!/bin/sh
# Check what a crawler sees on a deployed site. Run before and after a deploy:
# before, the crawl-signal checks should fail and say why; after, they should pass.
#
#   bin/check-live-seo.sh                       # https://anywherebuthollywood.com
#   bin/check-live-seo.sh https://staging.host  # any host
#
# Exits 1 if any check needs work.
set -u

BASE="${1:-https://anywherebuthollywood.com}"
UA='Mozilla/5.0 (compatible; abh-check)'
FAILED=0

fetch() {
	curl -sL --max-time 25 -A "$UA" "$1"
}

status() {
	curl -sL -o /dev/null -w '%{http_code}' --max-time 25 -A "$UA" "$1"
}

check() {
	if [ "$2" -eq 0 ]; then
		printf 'ok    %s\n' "$1"
	else
		printf 'FAIL  %s\n' "$1"
		FAILED=1
	fi
}

# An empty tag archive is not a page. The old build answered 200 with 102 KB and
# no robots meta, reachable from the tag links in every writeup.
code="$(status "$BASE/tag/metoo/")"
[ "$code" = "404" ]
check "an empty tag archive answers 404 (got $code)" $?

# One author, one thin archive: the users sitemap should not be served at all.
index="$(fetch "$BASE/wp-sitemap.xml")"
case "$index" in
	*wp-sitemap-users*)
		users=1
		;;
	*)
		users=0
		;;
esac
check "the sitemap index has no users child" "$users"

# A utility page belongs in neither the index nor the sitemap.
pages="$(fetch "$BASE/wp-sitemap-posts-page-1.xml")"
case "$pages" in
	*privacy-policy*)
		in_pages=1
		;;
	*)
		in_pages=0
		;;
esac
check "the pages sitemap leaves the privacy policy out" "$in_pages"

privacy="$(fetch "$BASE/privacy-policy-2/")"
case "$privacy" in
	*noindex*)
		noindex=0
		;;
	*)
		noindex=1
		;;
esac
check "the privacy policy is noindex" "$noindex"

# Every page that is not a film should describe itself rather than leave it to
# Google, and should carry a share card.
home="$(fetch "$BASE/")"
case "$home" in
	*'name="description"'*)
		desc=0
		;;
	*)
		desc=1
		;;
esac
check "the homepage has a meta description" "$desc"

case "$home" in
	*'property="og:'*)
		og=0
		;;
	*)
		og=1
		;;
esac
check "the homepage has a share card" "$og"

# The writeups are the site: unchanged, self-canonical, described.
movie="$(fetch "$BASE/wp-sitemap-posts-movie-1.xml" | grep -o '<loc>[^<]*</loc>' | head -1 | sed 's/<[^>]*>//g')"
if [ -n "$movie" ]; then
	code="$(status "$movie")"
	[ "$code" = "200" ]
	check "a writeup answers 200 ($movie)" $?
	body="$(fetch "$movie")"
	case "$body" in
		*"rel=\"canonical\" href=\"$movie\""*)
			self=0
			;;
		*)
			self=1
			;;
	esac
	check "the writeup canonicalises to itself" "$self"
else
	check "the movie sitemap lists a writeup" 1
fi

total=0
for child in $(printf '%s' "$index" | grep -o '<loc>[^<]*</loc>' | sed 's/<[^>]*>//g'); do
	count="$(fetch "$child" | grep -o '<loc>' | wc -l | tr -d ' ')"
	total=$((total + count))
done
printf '\n      %s advertises %s URLs\n' "$BASE" "$total"

exit "$FAILED"
