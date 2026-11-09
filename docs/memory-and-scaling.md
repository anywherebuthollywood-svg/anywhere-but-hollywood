# What a request costs, and where it breaks

Measured on 8 November 2026 against the local copy at `93641438`, PHP 7.4
(DevKinsta), with a temporary `shutdown` probe, `curl` against the FPM
container, and `wp eval`. Code citations were re-checked on 9 November 2026
against `f7da0ca0`, which split the library into Next Up, Someday, Watched and
Favorites and moved `abh_library_query()` into `library-store.php`. That pass
also caught the member-list sort this note had attributed to `profile.php`,
which has never held it. The numbers themselves are still the 8 November
measurements; they were not re-run. This is a record of what was measured, not
a proposal. Every number below was read from the database or the running site;
the ones that were not are listed at the end.

The question it answers: does this site have real walls at 1k, 10k and 100k
users, and what does the "256 MB" figure in that discussion actually refer to.

## The short version

There is no wall anywhere near 1k users, and none at 10k users either, but not
because the code is careful — because the catalogue and the membership are
small and the work is cached for twelve hours. The walls that do exist are not
traffic walls. They are:

1. **A per-request memory ceiling of 256 MB** (Kinsta's default), of which the
   heaviest ordinary page today uses **34 MB cold, 18 MB warm** — about seven
   times headroom.
2. **Two background jobs that walk the catalogue at 40 films a day.** At 10k
   films a full cycle takes 250 days, so the work quietly becomes a lie long
   before anything errors.
3. **One table that never deletes anything.** `wp_abh_offers` is 462 MB for
   8,521 films and 252 rows have ever been marked gone.

Ten thousand *visitors* breaks nothing. Ten thousand *films* starts to, and it
does so in the cron before it does so on a page.

## What the 256 MB actually is

`memory_limit` is a ceiling on PHP's own allocator (emalloc) **for one request
in one process**. It is not server RAM, not the database, not a monthly quota.
Everything in the request draws on it: WordPress, the mu-plugins, the theme,
every post object, and every array `update_meta_cache()` builds. PHP cannot
recover from crossing it — it is a fatal, not an exception:

```
PHP Fatal error: Allowed memory size of 268435456 bytes exhausted
(tried to allocate 20480 bytes) in .../wp-includes/...
```

`268435456` is 256 × 1024 × 1024, which is the string to grep for in the
error log when you are hunting one of these.

Two consequences worth writing down, because they are what makes this
invisible until it isn't:

- **It is per worker, so it is a concurrency budget.** Peak memory per request
  times concurrent workers is what decides whether the box holds. A 34 MB page
  is cheap; a 200 MB page would let an 8 GB container run a few dozen at once.
- **Dev cannot reproduce it.** The DevKinsta container reports
  `memory_limit = -1` — unlimited — for both FPM and CLI. A memory wall is
  therefore a production-only failure mode, and the only local evidence is the
  peak number, not an error.

`WP_MEMORY_LIMIT` does not save anything here: WordPress only raises the limit
*toward* it (40M on single site) when the ini is lower, and can never exceed
the ini ceiling. There is no `WP_MEMORY_LIMIT` line in `wp-config.php`, so the
ini value is the whole story.

## What a page costs today

Guest traffic with the caches cleared immediately before each request, so
"cold" means the page did its own work rather than reading a transient:

| Request | Peak (real) | Peak (emalloc) | Queries | Time |
|---|---|---|---|---|
| Homepage | 18.0 MB | 9.3 MB | 171 | 189 ms |
| Film page, warm | 18.0 MB | 9.7 MB | 196 | 243 ms |
| Film page, cold | **34.0 MB** | 32.0 MB | 182 | 480 ms |
| Film page 2, cold | 34.0 MB | 32.0 MB | 161 | 593 ms |

`memory_get_peak_usage( true )` is rounded up in 2 MB chunks, so the emalloc
column is the precise one.

The coldest ordinary page on the site uses **12% of a 256 MB ceiling**, and the
gap between warm and cold is **16 MB** on the chunk-rounded figure (22 MB on
emalloc) — one cache miss's worth of work. That gap is the interesting number:
it is what each expiry costs, and it is what has to be projected forward.

### The correction: the ranker reads writeups, not the catalogue

An earlier version of this analysis claimed film pages prime the whole
catalogue and would fatal around 2,700 films. That was wrong about the path.

`abh_movie_related_rank()` (`fb-visit.php:435`) takes `$pool = 'writeups'` and
adds `meta_query` on `abh_editorial != ''` unless the caller passes
`'catalog'`. Both call sites (`:499`, `:540`) take the default, and nothing in
the mu-plugins ever passes `'catalog'`. So the pool is **the 327 films with a
published writeup**, not the 626 published films — at 66.2 ms, 22 queries and
**+13.0 MB**, which is the same work showing up as the 16–22 MB cold-page gap
measured from the outside.

The `'catalog'` branch is dead code today. Measured directly it costs 113.6 ms
and **+50.6 MB**; the underlying fact behind that number is that
`update_meta_cache()` over every published film costs **+49.9 MB at 626 films,
81.6 KB per film**. Both are real. Neither is on a page view: the only code
that primes the whole catalogue is `abh_beyond_tmdb_candidates()`
(`beyond.php:483`), reached from the `abh_beyond_prefetch` action (`:885`,
calls at `:889` / `:892`) and `abh_beyond_populate()` (`:1154`) — the prefetch
and discover crons. On current data it returns nothing, which is why nobody
has ever seen it.

So there are two ceilings, and they are driven by different things:

| Path | Measured cost | Scales with | Fatal at (256 MB, ~25 MB baseline) |
|---|---|---|---|
| Film page, "More Like This" | +13.0 MB at 327 writeups | **how many films staff have written up** (~40 KB each) | ~4,500–6,000 writeups |
| beyond prefetch / discover cron | 81.6 KB per published film | **how many films are published** | ~2,600 films |

The near-term one is therefore a **cron**, not a page, and the page one is an
editorial ceiling rather than a user one. That is a materially better position
than the first draft of this note described, and the fix is the same either
way: stop rebuilding the fingerprint in the request.

## Where the walls are, by user count

Measured per-unit costs projected onto three account sizes. Today is 42
accounts, 626 published films, 327 writeups.

| Users | What actually gives | Why |
|---|---|---|
| **1,000** | Nothing. | `wp_usermeta` is 783 rows / 0.2 MB for 42 accounts; 1k accounts is ~18k rows. The taste cache is 17.2 KB per member, so ~17 MB of transients. Every wall is still the film side's. |
| **10,000** | The `wp_options` table, then the three user lookups. | 10k active members' taste caches are ~172 MB of `wp_options` on top of the 111 MB it already holds, with no object cache to move them out. `get_users()` on `abh_google_sub` is still a `wp_usermeta` scan with no `(meta_key, meta_value)` index, and the admin Users list still sorts by `user_registered`, which has none either. The mention box tries indexed `user_nicename` / `user_login` first and only then a `display_name` search. |
| **100,000** | Those three scans, then the login path itself. | A Google login still scans ~1.9M `wp_usermeta` rows to find one `abh_google_sub`, and the Users list sorts 100k rows on every page load. A mention that misses slug and login still falls through to an unindexed `display_name` search. Nothing here is fatal — it is latency that arrives as a plateau, not an error. |

The film axis is the one that errors, and it errors earlier:

| Films | What gives |
|---|---|
| 2,600 | `abh_beyond_tmdb_candidates()` runs out of memory inside the prefetch/discover cron. Symptom: the beyond rails stop refilling, no page error. |
| 4,500–6,000 writeups | The "More Like This" ranker runs out of memory on a cold film page. Symptom: a 500 on one page per 12-hour expiry, for whoever hits it first. |
| ~10,000 | The two 40-a-day refresh crons need 250 days for a full cycle, so offers and TMDB payloads are stale by a year well before the memory ceiling is reached. |
| any | `wp_abh_offers` grows at ~54 KB per discovered film and deletes nothing: 462 MB at 8,521 films. |

## The six things that cost

### 1. There is no object cache

Verified: no `object-cache.php` drop-in. Object Cache Pro is installed and
inert — `wp_using_ext_object_cache()` returns `false`. Every `set_transient()`
is therefore a row in `wp_options`, and every `get_transient()` is a query.

`wp_options` today: **18,415 rows, 111.2 MB of value bytes, 232.3 MB and
3.5 MB of index on disk, with 181.0 MB of that marked free.** That free space
is the churn: 18,025 transient rows (110.2 MB) written and expired into the
same table, never reclaimed because nothing runs `OPTIMIZE`.

The autoload column is the one piece of good news — 130 `on` plus 96 `auto`
rows, about 0.1 MB — so the cost is not bytes loaded on every request. It is
the *query per read*, and the fact that a signed-in member's view is never
page-cached: there is no full-page cache for logged-in traffic, so every
member page view is a recompute and a set of option reads.

### 2. The ranker rebuilds a fingerprint in the request

Covered above; the point to keep is that "More Like This" builds the pool's
fingerprints and primes their meta cache on every miss, then caches nine ids
for twelve hours under `abh_related_ids_v1_<id>_<n>`. The fix is to make the
similarity a stored thing (a table, or a meta row written by a job) rather
than a computation that a page has to finish inside a 256 MB request.

### 3. Cron coverage dies silently

Two refreshes each do 40 films a day:

- offers — `abh_offers_refresh_due_ids( 40 )`, `offers.php:432` and the loop
  at `:470`
- TMDB payloads — `abh_tmdb_refresh_batch( 40 )`, `movie-ensure.php:2023`

At 626 films that is a 16-day cycle, which is fine. At 10,000 films it is 250
days, so a film's offers are annually fresh. Nothing errors. The only signal
is `abh_tmdb_refresh_last` getting older.

### 4. Query counts per click

Measured on the library and pinboard paths, against the single-shelf library
that existed at `93641438`:

| Interaction | Queries |
|---|---|
| `resolve()` over 100 pins | ~700 |
| A first-time board render | ~966 |
| `abh_library_query` at 200 films | 1,405 |
| `library_images( 4_200 )`, one click | 1,203 |

`abh_library_query()` now lives in `library-store.php:1442`, and the listing
is four shelves (Next Up, Someday, Watched, Favorites) rather than one. These
counts were not re-measured on that shape. They are not memory problems; they
are the N+1 that makes a large library feel slow, and they multiply by
concurrency in exactly the way memory does.

### 5. Three lookups with no index underneath them

`SHOW INDEX` on the user tables, verbatim:

- `wp_usermeta`: `PRIMARY (umeta_id)`, `user_id`, `meta_key`
- `wp_users`: `PRIMARY (ID)`, `user_login_key`, `user_nicename`, `user_email`

So there is no index for `user_registered` and none for `display_name`. The
three lookups that depend on them are still three, though two have changed
shape since the first draft: one is a fallback rather than the first hop, and
one was never in the file this note first named.

- `get_users()` filtered by `abh_google_sub` — `google-login.php:284`. Still
  an unindexed `wp_usermeta` scan on `(meta_key, meta_value)`.
- the `@mention` resolver — `abh_mention_find_user()` at `comments.php:719`.
  Staff is resolved by comparing aliases on one already-loaded user. Everyone
  else is `get_user_by( 'slug', … )` then `get_user_by( 'login', … )`, which
  hit `user_nicename` and `user_login`. Only if those miss does it call
  `get_users()` with `search_columns => display_name` (`:767`), which is still
  an unindexed `display_name LIKE`.
- the admin Users list's `ORDER BY user_registered` — in `library-store.php`,
  where the `users_list_table_query_args` filter sets `orderby => registered`
  at `:2033` for a table that would otherwise sort by name; `WP_User_Query`
  turns that into `ORDER BY user_registered`. The default is set even earlier,
  in the `load-users.php` handler at `:2019`. The first draft of this note put
  this at `profile.php:1948`, which was simply the wrong file — `profile.php`
  is 1,376 lines and holds no such query, and the sort has sat in
  `library-store.php` since before the split (at `:1909` on the `93641438`
  base). The other `user_registered` reads really are properties on an
  already-loaded `WP_User`, at `:1971` and `:2091`.

At 42 accounts this is free. All three get monotonically slower with every
signup, and all three are fixed by two indexes on `wp_users` and one prefix
index on `wp_usermeta`.

### 6. The offers table never deletes

`wp_abh_offers` is the largest object in the database: **1,377,772 rows /
8,521 films / 462 MB** (257.8 MB data, 204.4 MB index, 7 MB free), against a
catalogue of 626. Only **252 rows have ever been marked gone** and none have
been removed. That is 54 KB per discovered film, and it grows with TMDB
discovery — including films that are never published.

## What to do, in order

Ranked by how much ceiling each buys per hour of work.

1. **Turn the object cache on.** Object Cache Pro is already installed and
   doing nothing. Enabling it on the site is the only change in this list that
   needs no code: it moves 110 MB of transients out of `wp_options`, makes the
   taste and related caches real caches instead of query-per-read rows, and
   takes the `wp_options` table off the hot path entirely.
2. **Store the similarity instead of computing it.** A `wp_abh_similar` row
   per film, or `abh_related_ids` written as meta by a job, turns the "More
   Like This" read into one lookup of nine ids. That deletes the 13 MB cold
   cost, the 66 ms, the 22 queries, the 12-hour expiry cliff and the writeup
   ceiling in one move — and it is the same change the beyond cron needs, so
   do it once and use it in both places.
3. **Index the three user lookups.** A `(meta_key, meta_value)` prefix index on
   `wp_usermeta` for `abh_google_sub`, which fires on every Google login; plus
   `display_name` and `user_registered` on `wp_users`, for the mention fallback
   and the admin Users list's sort. Cheap, and Google login is the item here
   that gets worse every day regardless of traffic.
4. **Make the crons cover the catalogue they claim to.** Drive the due list
   from `last_seen` and run as many bounded batches as fit, rather than a
   fixed 40, and record a date that can be alerted on when it goes stale.
5. **Prune `wp_abh_offers`.** Delete `gone = 1` rows older than a season, and
   rows whose `tmdb_id` is not in the catalogue. 462 MB with 7 MB free is a
   table that has never been maintained.
6. **Reclaim `wp_options`.** 181 MB of free space inside a 232 MB table is
   worth one `OPTIMIZE` after the object cache makes the churn stop.
7. **Then** the library N+1s, which are latency rather than ceiling.

## How to re-measure

Memory has to be measured in FPM, not in CLI — `wp eval` runs in a different
process with a different baseline. Drop this in `wp-content/mu-plugins/`,
clear the transients the page uses, hit the page, and remove it:

```php
add_action( 'shutdown', function () {
	error_log( sprintf( "%s peak=%.1fMB emalloc=%.1fMB %dms q=%d",
		$_SERVER['REQUEST_URI'],
		memory_get_peak_usage( true ) / 1048576,
		memory_get_peak_usage( false ) / 1048576,
		( microtime( true ) - $_SERVER['REQUEST_TIME_FLOAT'] ) * 1000,
		get_num_queries() ), 3, '/tmp/abh-peak.log' );
}, 9999 );
```

The per-unit costs in this note come from `wp eval` against the real
functions, reading `memory_get_usage()` immediately before and after the call:

```sh
# what the film page's ranker costs, cold
wp eval 'delete_transient( "abh_related_ids_v1_24958_9" );
	$m = memory_get_usage(); $t = microtime( true );
	$html = abh_movie_more_like_this_markup( 24958 );
	printf( "%.1f ms, +%.1f MB, %d chars\n", ( microtime( true ) - $t ) * 1000,
		( memory_get_usage() - $m ) / 1048576, strlen( $html ) );'
# what priming the whole catalogue costs
wp eval '$m = memory_get_usage();
	update_meta_cache( "post", get_posts( array( "post_type" => "movie",
		"post_status" => "publish", "fields" => "ids", "posts_per_page" => -1 ) ) );
	printf( "%.1f MB\n", ( memory_get_usage() - $m ) / 1048576 );'
# the two ceiling denominators, and the tables that grow
wp db query "SELECT COUNT(*) FROM wp_posts WHERE post_type='movie' AND post_status='publish'"
wp db query "SELECT COUNT(*) FROM wp_postmeta pm JOIN wp_posts p ON p.ID=pm.post_id
	WHERE pm.meta_key='abh_editorial' AND pm.meta_value<>'' AND p.post_status='publish'"
wp db query "SHOW TABLE STATUS" | grep -E 'wp_options|wp_abh_offers'
```

And the one number that actually matters, on the box it matters on:

```sh
wp eval 'echo ini_get( "memory_limit" ), "\n";'      # expect 256M on Kinsta
grep -r "bytes exhausted" ~/logs/ | tail
```

## What is still unverified

- **The 256 MB itself.** The Kinsta documentation page for PHP ini settings
  would not render for automated fetches (it answers with an image), so 256 MB
  is the figure this analysis was sized against, not one confirmed on this
  account. `wp eval 'echo ini_get("memory_limit");'` on live settles it, and
  if the plan is a larger one the two ceilings move proportionally.
- **The live catalogue size.** Every measurement here is from the local copy:
  42 accounts, 626 published films, 327 writeups, 4,778 posts. The distance to
  each ceiling is live minus these, so the live counts are the thing to read
  before trusting any estimate above.
- **The user-axis projections.** They assume every active member holds a warm
  17.2 KB taste cache at once. Real churn may be lower, which would make
  10,000 users cheaper than the table says.
- **The writeup ceiling's baseline.** "~25 MB of baseline and spike" is a
  guess sitting on top of a measured 34 MB page; a page that also renders a
  long thread will start higher.
