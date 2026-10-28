# What a crawler can already see

Baseline taken against the live site on 18 October 2026 with `curl` and an
anonymous user agent, on a clean tree at `6b6fd00`. Nothing here is a guess
about ranking. It is what the pages actually return.

## The short version

The writeups are in good shape and the catalog is deliberately quiet. What is
missing is everything in between: pages that are not a film have no
description, no share card and, on the category pages, no canonical. Four
pages that no one needs in an index are indexable and listed in a sitemap.

## What is already right

| | |
|---|---|
| Writeups advertised | 236, from `wp-sitemap-posts-movie-1.xml` |
| Catalog pages advertised | none — see below |
| Catalog page head | `max-image-preview:large, noindex, follow`, a canonical, a description |
| Writeup head | title, self-canonical, description, `og:video.movie`, `og:image`, Movie JSON-LD |
| Missing pages | real 404 with a "Page not found" title |
| Retired paths | 301 to the live page |

The sitemap and the `noindex` agree, and that is the part worth keeping. The
movie sitemap is filtered by `wp_sitemaps_posts_query_args` in `seo.php` to
posts with an editorial, no draft flag and no hold, plus — since 28 October — a
catalog page an approved comment has landed on (see *A commented catalog page*
below), so a published catalog page nobody has written up or talked about never
appears in it — `/movie/11986/` is `noindex, follow`
while `/movie/house-1977/` is listed and indexable. `www` redirects to the apex,
`/index.php` redirects to `/`, a movie without its trailing slash redirects to
the slashed URL, and `/home`, `/front`, `/about-us`, `/library-2`,
`/my-library` and `/blog-2` are 301s rather than duplicates.

`robots.txt` is minimal and correct: everything allowed except `/wp-admin/`,
with the sitemap declared.

Sitemap counts as published today:

| Sitemap | URLs |
|---|---|
| `posts-movie` | 236 |
| `posts-page` | 9 |
| `posts-post` | 1 |
| `taxonomies-movie_category` | 3 |
| `taxonomies-category` | 1 |
| `users` | 1 |

## Where it leaks

Everything below was true when it was measured. The first item under *What to
try* is now implemented on `seo-visibility`; the rest is still open.

**Nothing except a film has a description or a share card.** The homepage
returns zero matches for `name="description"` and `property="og:`. So do
`/about/`, `/blog/`, `/movie-index/`, `/movie-search/`, `/contact/`,
`/register/`, `/privacy-policy-2/`, the one blog post and the three category
pages. All of that markup is emitted from `movie-page.php`, which a non-movie
page never reaches. Google writes its own snippet for every one of those URLs,
and a shared link shows no card at all.

**Four pages are indexable that should not be.** `/login/` (which has no
canonical either), `/register/`, `/privacy-policy-2/` and `/author/adam-2/` all
return 200 with nothing telling a crawler to stay out. Two of them are in the
pages sitemap; the author archive is in `wp-sitemap-users-1.xml`, and its title
is "Anywhere But Hollywood – Anywhere But Hollywood".

**One sitemap entry is a redirect.** The pages sitemap lists `/library/`, which
returns 302 to the login screen for anyone without a session. A sitemap should
not advertise a URL that bounces, and a crawler that follows it learns the page
is a door.

**The three category pages have no canonical.** `/movies/cult/`,
`/movies/independent/` and `/movies/international/` return a title, an `h1` and
WordPress's `max-image-preview:large`, and nothing else — no canonical, no
description, no `og:`. These are the pages a "cult films" search could land on,
and they say nothing about themselves. There are only three, so the thinness is
also a content question, not just a markup one.

**`http://` answers 200 instead of redirecting**, and no `strict-transport-security`
header is sent. The canonical points at `https://` so indexing should
consolidate on its own, but every crawler fetches both schemes.

**Nothing links the writeups to each other.** `abh_seo_movie_link_index()` turns
the first mention of another film's title into a link, capped at six per page,
but it is attached to `the_content` for `is_singular( 'post' )` — and the site
has exactly one post. The 236 writeups are reachable from the homepage (45
links) and otherwise only through links written by hand. On a site whose value
is 236 opinions about overlooked films, that is the largest structural gap in
this document.

**The blog is one post — and as of 18 October, none.** `/blog/` listed a single
entry, `/research-journal-olive-thomas/`, which until the fallback below landed
had a canonical but no description or share card. That entry is a draft now, so
the page prints "No blog posts yet." and stays out of both the sitemap and the
index until something is published there.

## What Search Console showed

Connected on 18 October 2026, and it answered the question the rest of this
document could only narrow down. **Twenty-nine pages indexed, and not one of them
is a writeup:**

- Twenty-two empty tag archives — `/tag/contactee-movement/`, `/tag/astronaut/`,
  `/tag/conspiracy/`, `/tag/john-f-kennedy/` and the rest.
- `/category/the-stories-we-tell-in-the-dark/`, the one category with a post.
- `/` and `/about/`, last crawled 5 and 18 October.
- `/page/6/`, pagination of the front page.
- Five URLs from the old site that now answer 404: `/7007-2/`,
  `/podcast-9b-cryptids-kooks-conspiracies-discovering-bigfoot-2/`,
  `/mm-m-49-curses-poltargeist-…`, `/anywhere-but-hollywood-interview-with-steven-richards/`
  and `/author/john/page/2/`. Those fall out on their own now that they 404.

The cause was sitting in the database. The site still carries **778 tags and
thirteen categories, and every one of those tags has zero published posts** — as
do twelve of the thirteen categories. WordPress answers a term archive whether or
not anything is in it, so roughly 790 URLs returned 200 with an empty loop. They
are also exactly the URLs Google already knew, because they belonged to the
previous version of the site. Google crawled the tags on 2–6 October, filed
twenty-two of them, and never got as far as `/movie/`.

That is a soft-404 farm: the site's shape, as Google sees it, is eight hundred
empty pages, and the crawl of a young domain went there instead of to the 236
writeups. Nothing was blocking the writeups — each one is 200, self-canonical, in
the sitemap, and free of `noindex`, and the homepage links 45 of them.

Markup was not the reason the site is invisible, and neither was crawling:

- `robots.txt` allows everything but `/wp-admin/` and declares the sitemap.
- Googlebot, bingbot and Applebot each get the full homepage (200, 118 KB), with
  no `X-Robots-Tag`.
- The sitemaps are valid and the taxonomy sitemaps already skip empty terms.

Fixed on `seo-visibility`, measured on DevKinsta: an empty archive answers 404 and
carries `noindex, follow`; `/register/`, `/library/` and `/movie-search/` are
`noindex` and out of the pages sitemap; the users sitemap is gone.

That branch is on Live as of 18 October 2026, uploaded as one file:
`wp-content/mu-plugins/abh/seo.php` (`7e38195a…`, 882 lines). The file it
replaced is kept at `/www/anywherebuthollywood_264/seo.php.pre-seo-visibility.bak`
(`5b51fafd…`, 608 lines, the same bytes as `main`). Measured against the Live
origin afterwards: an empty archive answers 404, the index lists five children
and no users sitemap, the total is 246, the privacy policy carries
`max-image-preview:large, noindex, follow` and is out of the pages sitemap, and
the homepage gained a description and an OG card. The page cache had to be
cleared first: SFTP does not do it, and the origin went on serving the old HTML,
sitemaps included, so a deploy looks like a no-op until it is. The eight checks
are `bin/check-live-seo.sh <host>`, which exits 1 while one of them needs work,
and all eight pass on plain requests now.

A second deploy later on 18 October added the scheme redirect and the last
missing description: `seo.php` (`6d6278c0…`, 935 lines), with the file it
replaced at `/www/anywherebuthollywood_264/seo.php.pre-scheme.bak`
(`7e38195a…`, 882 lines). Four things are worth keeping. `http://` now answers
301 to the https URL, but only for a URL that is not still in the page cache —
Kinsta keys the cache by scheme, so the http copy of a popular page answered 200
for a while after the purge, which reads exactly like a redirect that does not
work. The redirect tests `X-Forwarded-Proto` and not `is_ssl()`, because
Cloudflare terminates TLS and the origin cannot see the visitor's scheme: read
`is_ssl()` there and the redirect either never fires or fires forever. It runs
on `init`, moves `GET` and `HEAD` only, so a POST is not turned into a GET by the
301. And `/movie-index/` had no prose to summarise — its body is
`[abh_movie_index]` — so it now takes its description from copy in the plugin,
which is the only page that needed an override. `bin/check-live-seo.sh` grew to
eleven checks: the four term descriptions have to be present, distinct and not
the tagline, and the scheme has to redirect.

Later on 18 October the last `post` came off the site as well. The only published
one was *Olive Thomas Research Journal* (ID 5783), a research notebook that was
never written for a reader, and it was the single thing holding
`the-stories-we-tell-in-the-dark` open. It is a draft now. That leaves the site
with no published `post` at all, and three consequences follow on their own: the
category archive 404s on the empty-archive rule, the posts and category sitemaps
stop being served, and the index advertises **243 URLs** from three children
(4 pages, 236 writeups, 3 film categories). The category archive was one of the
twenty-nine URLs Search Console had indexed, so it leaves the index the same way
the empty tags do — by answering 404 rather than being left as thin content.

Measured again on 19 October the index advertises **244** from the same three
children, and nothing about the rule changed: *Ballad of a Soldier* (movie ID
15241) was published on 18 October at 18:30 UTC, after the count above, so the
writeups are 237 and the pages and film categories are still 4 and 3. A
content change moves this number; the sitemaps only follow.

What that change exposed is `/blog/`, which is a shortcode over the posts: with
none published it prints "No blog posts yet." and, before, carried no
`noindex` — a thin page advertised in the pages sitemap, created by a content
decision rather than a code one. `seo.php` now keeps the blog page out of the
sitemap *and* the index for exactly as long as nothing is published
(`abh_seo_blog_page_is_empty()`), which flips back on its own the day something
is, so nobody has to remember to undo it. The checker grew the matching pair of
claims: a category archive no sitemap advertises answers 404, and the blog page is
in the sitemap exactly when it is indexable. Thirteen checks, all passing.

Both directions of that rule were then walked on DevKinsta, because a rule that
has only ever been seen in one state is a guess. Publishing the notebook again
brought back the posts and category sitemaps (the index went from 3 children to
5, and from 243 URLs to 246), returned the story archive to 200 with only
`max-image-preview` in robots and a self-canonical, and put `/blog/` back in the
pages sitemap without `noindex` — **no code change, no deploy, nothing to
remember**. The checker passed the blog claim in that state, and the seo spec
went from 13 passed / 1 skipped to 14 passed / 0 skipped, since the test that
skips while no term has a post had something to test. Drafting it again
restored 3 children, the 404s and the skip. The only thing publishing does not
restore is participation in the checker's category claim, which skips rather
than fails while no category sitemap exists.

One measurement correction worth keeping, because it cost time twice. Two caches
sit in front of the origin: Kinsta's page cache and Kinsta CDN on Cloudflare,
visible as `ki-cf-cache-status` alongside `cf-cache-status`, with HTML carrying
`s-maxage=86400`. The origin purge reaches both, but the edge can go on serving
the old copy for up to a minute afterwards — and for a day if the purge is
skipped — so a freshly deployed 404 reads as 200 at the edge while the origin is
already right. Verify at origin with `?nc=1` before concluding the code is wrong.
DevKinsta reproduces the same thing locally: a `/blog/` read within seconds of
publishing still carried the `noindex` the page had a minute earlier, which is
how a correct rule was briefly mistaken for a broken one.

`/wp-sitemap.xml` was submitted on 18 October 2026 and Search Console answered
`Success` with **0 discovered pages**. That is the expected reading on the day an
index is submitted: the children are fetched and counted in a later pass, and
until then the parent shows nothing. The children are healthy — all six answer
200 `application/xml` to Googlebot's sitemap fetcher and between them declare
251 URLs (1 post, 9 pages, 236 writeups, 1 category, 3 film categories, 1
author). The parent settles at 246 now the branch is deployed, as measured on
Live, since the users sitemap, three utility pages and the privacy policy leave.
A parent still reading zero after three days is a Cloudflare question, not a
WordPress one: every response carries `set-cookie: __cf_bm`, so Bot Management is
active in front of the origin, and the setting to check is whether verified bots
are allowed through.

Two things stand unchanged. Nothing on the open web links here, which is the other
way a crawler learns a domain exists. And the domain has history a crawler
remembers even when a person forgets it: the Wayback Machine has the brand at this
address from 2013 to 2018 ("Cult, Vintage, and Obscure Film"), a different site
titled "Question Everything" in 2019, HugeDomains parking in 2022, and in June
2024 a Chinese sports-betting doorway (万搏电竞官网). It was re-registered on 9
November 2025 and the current site was live by 11 February 2026. Whether that
became a manual action is visible only in Search Console's Manual actions and
Security issues reports.

The query itself is also unforgiving: exact-phrase search for "anywhere but
hollywood" returns Send Anywhere, Anywhere.com and Movies Anywhere, because the
brand competes with three large entities on the word *anywhere*.

## What to try, cheapest first

1. **Submit `wp-sitemap.xml` in Search Console** — done 18 October. What remains
   is URL Inspection → **Request indexing** on `/` and three writeups. Nothing
   else moves 236 known URLs into the index on a domain this young.
2. **Empty archives** — done on `seo-visibility`: 404 plus `noindex, follow`, so
   the ~790 leftover terms drop out instead of being refiled as thin content.
   Deleting the 778 orphaned tags in the database would be tidier still.
3. **A `wp_head` fallback in `seo.php`** — done on `seo-visibility`:
   `abh_seo_head_fallback()` gives every page that is not a writeup a
   `description` (excerpt, else opening words, else tagline; the front page leads
   with the site name), `og:` and `twitter:` tags, and a `WebSite` entity with the
   brand as `name`. `tests/seo.spec.js` covers it.
4. **Archives and legal pages** — done on `seo-visibility`:
   `/privacy-policy-2/` is `noindex, follow` and out of the pages sitemap, and
   `/login/` already carried `noindex, noarchive` from core. Every term archive
   now prints a self-canonical, and a paged one points at itself rather than at
   page one. What is still missing is the copy: all four term archives that
   answer 200 — `the-stories-we-tell-in-the-dark`, `cult` (171 films),
   `independent` (196) and `international` (174) — have an empty description, so
   today all four fall back to the same tagline as their meta description.
   Writing a line or two into each term's Description field is a content task
   rather than a code one, and it is the last duplicate description on the site.
   **Done 18 October**, in the terms themselves rather than in code, so no deploy
   carried it: `cult` (134 characters), `independent` (123), `international`
   (137) and `the-stories-we-tell-in-the-dark` (111), each naming what that
   archive actually holds. `independent` names no films on purpose — Daisies,
   House, Dust Devil and Hard to Be a God sit under both it and `international`,
   so any claim about a specific film's financing there would have been false.
   `/movie-index/` was the fifth page still on the tagline, and it took a small
   override because a shortcode has nothing to summarise. The story category's
   copy is now dormant: the archive 404s since its only post was drafted, so the
   description is there for whenever one is published, and checked by nothing.
5. `http → https` 301: **done in `seo.php`**, which is where it could be done
   without account access; HSTS is still worth setting at Cloudflare, where it
   covers static assets too and is the layer that would survive a plugin being
   deactivated.
6. Decide whether writeups should cross-link automatically — allow the linker to
   run on `movie` as well as `post`. This is the only item here that changes how
   the pages relate rather than how they present.
7. Everything past that needs Google to have indexed something: which queries
   land, which writeups get impressions without clicks, and whether
   `/movie-index/` spends crawl budget on catalog pages that are noindex by
   design (the ones a reader has commented on are indexable now, so part of that
   budget goes to pages with something of their own on them).

## A commented catalog page

A catalog page is TMDB's record poured into this site's template: the synopsis,
the cast and the pressings are all on the open web already, which is why the
whole catalog was kept out of the index. That is still the default, and it now
has one exception — **a catalog page an approved comment has landed on is
indexable**, because the comment is the first thing on it that is this site's
own words. Commenting needs an account and comments are moderated, so the page
is not being opened to drive-by spam: it earns the exception by carrying unique
data.

One fact decides all of it. `abh_movie_is_indexable()` in `seo.php` asks
`abh_movie_has_public_comment()` when the film has no writeup. Pending, spam
and trashed comments are not public and do not count; a pingback is somebody
else's page talking; and a draft or held writeup keeps its page quiet whether or
not the film has been discussed — the embargo comes first.

- **Robots.** `max-image-preview:large, noindex, follow` until the comment is
  approved, `max-image-preview:large` after.
- **The sitemap.** `abh_seo_sitemap_movie_ids()` writes the same rule as one SQL
  query, because asking it post by post would be several meta reads for every
  film on the site. The movie sitemap lists the page from the moment the rule
  does, and drops it when the last comment goes.
- **The URL.** The first approved comment mints the public slug a catalog page
  never had — `/movie/46175/` becomes `/movie/daughters-of-darkness-1971/` — and
  the numeric URL 301s to it. Deleting the last comment gives the slug back and
  the film answers at its numeric URL again. `comment_post`,
  `transition_comment_status` and `deleted_comment` all call
  `abh_seo_assign_slug_if_indexable()`, which now runs unconditionally instead
  of only when the page is indexable, so a page that stops being indexable stops
  wearing a pretty URL too.
- **The canonical.** The page itself either way, so a crawler that found it
  while it was quiet is told the same thing it will be told later.

Walked on DevKinsta on 28 October 2026 on film 46175 (*Daughters of Darkness*:
no writeup, no comments, comments open), starting with a comment held for
moderation — `noindex, follow` and absent from `wp-sitemap-posts-movie-1.xml`.
Approved: the slug above, the numeric URL 301 to it, no `noindex`, a
self-canonical, and one more URL in the movie sitemap. Comment deleted: the
numeric URL is 200 with `noindex, follow` again, the slug gone, the sitemap back
where it started. `tests/seo.spec.js` walks those three states through
`tests/support/seo.php`, which borrows a catalog page and puts it back exactly
as it found it.

What this does not do is decide that a film is worth indexing on one comment.
That is the bet: one is enough. Pushing a commented page at other readers so
they can join it — the next piece of this — is what would make a second comment
likely rather than hoped for.

## How this was measured

`curl` with a plain user agent against `https://anywherebuthollywood.com`:
`robots.txt`, the sitemap index and each child sitemap, the head of the
homepage, a writeup, a catalog-only movie, a category page, the author archive,
the one post, and the seven static pages; plus status codes for `http://`,
`www`, `/index.php`, unslashed movie URLs and two deliberately missing paths.
