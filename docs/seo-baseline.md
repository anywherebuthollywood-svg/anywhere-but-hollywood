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
posts with an editorial, no draft flag and no hold, so a published catalog page
with no writeup never appears in it — `/movie/11986/` is `noindex, follow`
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

**The blog is one post.** `/blog/` lists a single entry, and
`/research-journal-olive-thomas/` has a canonical but no description or share
card.

## Why a brand search finds nothing

Markup was never the reason the site is invisible. Measured on 18 October 2026:

- `robots.txt` allows everything but `/wp-admin/` and declares the sitemap.
- Googlebot, bingbot and Applebot each get the full homepage (200, 118 KB), with
  no `X-Robots-Tag` and no `noindex` meta.
- There is no `google-site-verification` meta tag and no `_google-site-verification`
  TXT record, so Search Console is not connected: the sitemap has never been
  submitted and URL Inspection has never been run. Site Kit *is* installed and
  firing GA4 through `GT-TBNTTS89`, so connecting Search Console is a few clicks
  in a plugin that is already there.
- Nothing on the open web links here, which is the other way a crawler learns a
  domain exists.

The domain itself has history a crawler remembers even when a person forgets it.
The Wayback Machine has the brand at this address from 2013 to 2018 ("Cult,
Vintage, and Obscure Film"), a different site titled "Question Everything" in
2019, HugeDomains parking in 2022, and in June 2024 a Chinese sports-betting
doorway (万搏电竞官网) on a 301. It was re-registered on 9 November 2025 and the
current site was live by 11 February 2026.

No submission, no links, and a domain that spent 2024 as a gambling doorway is
enough to keep a site out of a brand search for a long time without any single
thing being broken. Two things also work against the query itself: exact-phrase
search for "anywhere but hollywood" returns Send Anywhere, Anywhere.com and
Movies Anywhere, because the brand competes with three large entities on the word
*anywhere*; and all 236 writeups carry a `lastmod` of 1 October 2026, so the
content is two weeks old.

Search Console is where this becomes answerable: Crawl stats say whether Googlebot
has ever fetched a page, and Manual actions and Security issues are the only
places the domain's own history would surface.

## What to try, cheapest first

1. **A `wp_head` fallback in `seo.php`** — done on `seo-visibility`:
   `abh_seo_head_fallback()` gives every page that is not a writeup a
   `description` (excerpt, else opening words, else tagline; the front page leads
   with the site name), `og:` and `twitter:` tags, and a `WebSite` entity with the
   brand as `name`. `tests/seo.spec.js` covers it.
2. Indexing hygiene: `noindex, follow` on `/login/`, `/register/`,
   `/privacy-policy-2/` and the author archive; drop the users sitemap and the
   `/library/` entry from the pages sitemap. If the archive is ever meant to be
   public, give it a real title and canonical first.
3. Category pages: self-canonical, and a description built from the term
   description, which needs to be written for all three.
4. `http → https` 301 and HSTS at Cloudflare.
5. Decide whether writeups should cross-link automatically — allow the linker to
   run on `movie` as well as `post`. This is the only item here that changes how
   the pages relate rather than how they present.
6. Everything past that needs Search Console: which queries already land, which
   writeups get impressions without clicks, and whether `/movie-index/` is
   spending crawl budget on catalog pages that are noindex by design.

## How this was measured

`curl` with a plain user agent against `https://anywherebuthollywood.com`:
`robots.txt`, the sitemap index and each child sitemap, the head of the
homepage, a writeup, a catalog-only movie, a category page, the author archive,
the one post, and the seven static pages; plus status codes for `http://`,
`www`, `/index.php`, unslashed movie URLs and two deliberately missing paths.
