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

# A term archive no sitemap advertises should not answer 200. The category and
# tag sitemaps are gone because nothing is published under them, so the story
# category -- one of the twenty-nine URLs Google had indexed -- should 404 now.
# If a post is ever published there the category sitemap returns and this skips.
case "$index" in
	*wp-sitemap-taxonomies-category*)
		cats_published=1
		;;
	*)
		cats_published=0
		;;
esac
if [ "$cats_published" -eq 0 ]; then
	code="$(status "$BASE/category/the-stories-we-tell-in-the-dark/")"
	[ "$code" = "404" ]
	check "a category archive no sitemap advertises answers 404 (got $code)" $?
fi

# The blog page is a shortcode over the posts. While no post is published it says
# "No blog posts yet.", and seo.php keeps it out of both the sitemap and the
# index until one is. The two should therefore never agree.
case "$pages" in
	*"/blog/"*)
		blog_in_sitemap=1
		;;
	*)
		blog_in_sitemap=0
		;;
esac
blog_noindex=0
case "$(fetch "$BASE/blog/" | grep -i -m1 'name=.robots.')" in
	*noindex*)
		blog_noindex=1
		;;
esac
[ "$blog_in_sitemap" -ne "$blog_noindex" ]
check "the blog page is in the sitemap exactly when it is indexable" $?

# Four archives that fall back to the tagline give Google four identical
# snippets. Each should say what it holds, and no two should say the same thing.
# The film categories are the three that still hold films: the story category
# lost its only post on 18 October and now 404s, checked below.
description_of() {
	fetch "$1" | grep -o '<meta name="description" content="[^"]*"' | head -1 | sed 's/.*content="//; s/"$//'
}

tagline='Unusual Movies for Unusual People'
seen=''
terms=0
for path in /movies/cult/ /movies/independent/ /movies/international/; do
	desc="$(description_of "$BASE$path")"
	if [ -z "$desc" ] || [ "$desc" = "$tagline" ]; then
		printf '      %s still falls back to the tagline\n' "$path"
		terms=1
		continue
	fi
	case "$seen" in
		*"|$desc|"*)
			printf '      %s repeats another archive description\n' "$path"
			terms=1
			;;
	esac
	seen="$seen|$desc|"
done
check "every term archive describes itself in its own words" "$terms"

# The movie index is built from a shortcode, so there is no excerpt and no prose
# for the fallback to read; it carries its description where the copy lives.
index_desc="$(description_of "$BASE/movie-index/")"
if [ -n "$index_desc" ] && [ "$index_desc" != "$tagline" ]; then
	index_desc_ok=0
else
	index_desc_ok=1
fi
check "the movie index describes itself (${#index_desc} characters)" "$index_desc_ok"

# One scheme, one URL. The redirect is seo.php's, not the proxy's, so it is
# worth checking from outside.
case "$BASE" in
	https://*)
		hop="$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' --max-time 25 "http://${BASE#https://}")"
		case "$hop" in
			'301 https://'*|'308 https://'*)
				scheme=0
				;;
			*)
				scheme=1
				;;
		esac
		check "http:// redirects to https (got ${hop%% *})" "$scheme"
		;;
esac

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
