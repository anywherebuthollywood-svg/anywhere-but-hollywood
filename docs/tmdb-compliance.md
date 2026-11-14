# TMDB terms of use — what binds us, and what we fixed

Decision record. Read this before changing anything that displays, stores, or
sends TMDB data — including the Claude draft pipeline.

Clause text below is quoted from the **API Terms of Use**, last updated
20 October 2023 (operated by TiVo Platform Technologies LLC), retrieved
2026-10-13. The live host refuses automated reads, so the terms were read via
the Wayback Machine and the attribution rules via the developer FAQ. **Paragraph
3 (Attribution) of the terms could not be retrieved verbatim** — both routes
truncate before it — so the FAQ's restatement is the operative wording here.
Re-read the terms directly before the letter goes out.

## The clauses that actually constrain us

| Clause | Text | What it means here |
|---|---|---|
| §1.A License | licensed "non-exclusive, non-transferable, **non-sublicensable**" | TMDB data may not be handed to a third party as if we could grant it |
| §1.A (reservation) | TMDB "reserves all rights not expressly granted herein, including the right to make **derivatives** of the TMDB APIs or TMDB Content, or to use the TMDB APIs or TMDB Content in connection with, or for training, a **machine learning or artificial intelligence** based Application" | TMDB keeps the AI rights for itself. Note this is a *reservation*, **not** an express user prohibition — but it shows they are alive to the question |
| §1.B Conditions | licence "expressly conditioned on" ongoing compliance with the TMDB Terms and "Giving TMDB attribution for **all** TMDB Content" | attribution is a condition of the licence, not a courtesy |
| §1.C Restrictions | "**Cache, for longer than 6 months, any information obtained through or from TMDB or the TMDB APIs.**" | the ceiling that governs every stored `cf_*` field |
| FAQ (attribution) | "You shall place the following notice prominently on your application: **'This product uses the TMDB API but is not endorsed or certified by TMDB.'**" | exact string required; must sit in an "About" or "Credits" section; logo must be an **approved** one, less prominent than our own mark, and not modified in colour, aspect ratio, flipped or rotated |
| FAQ (commercial) | API is "**free to use for non-commercial purposes**"; commercial use needs a licence from sales. "'Commercial' if the primary purpose is to create revenue for the benefit of the owner." | **the controlling question for this site** |

## Fixed 2026-10-13

Two pre-existing defects, both in the credit block. Neither was caused by the
Claude work; both were found while auditing whether drafting changes would
create new exposure.

**1. The notice was a paraphrase.** `abh_tmdb_attribution_markup()`
(`movie-page.php`) rendered *"This website uses TMDB and the TMDB APIs but is not
endorsed, certified, or otherwise approved by TMDB."* The FAQ requires the exact
sentence above. Now verbatim, with a comment saying not to reword it. Verified
in live page output: both the `compact` (search results) and `block` (About /
footer) variants render the required string.

**2. The logo was a hand-drawn imitation.** `assets/tmdb-logo.svg` was a 351-byte
file someone had built from a `<rect>`, a `<path>` triangle and a `<text>`
element reading "TMDB" in Helvetica — not an approved asset, and a `<text>`
wordmark cannot match the real one. Its `viewBox` was `0 0 210 80` while the
markup declared `width="80" height="36"`, so the two disagreed; CSS
(`.abh-tmdb-credit-logo img{width:72px;height:auto}`) neutralised any visible
squash, but the attributes were still wrong. Replaced with **Primary short
(blue)** from TMDB's approved set, byte-for-byte at SHA-256
`5bdc75aa…f5c4` — which is the hash embedded in TMDB's own filename, so the
asset is provably unmodified. It is a light gradient mark, so it stays legible
on the dark theme with no `dark-mode.css` change. `width="72" height="31"` now
matches the asset's true 2.334:1 ratio and the CSS render size.

Approved assets, for future reference:
`https://www.themoviedb.org/assets/v4/logos/v2/` — `blue_short` (alt short),
`blue_long_1` (alt long), `blue_long_2` (primary long), `blue_square_1`
(primary short), `blue_square_2` (primary full). Brand colours: `#0d253f`,
`#01b4e4`, `#90cea1`.

## Wired 2026-10-13 — the ceiling on derived beats

Reduced plot beats (`cf_plot`) are a reduction of TMDB's `overview`, so they are
information obtained from TMDB and sit under the same §1.C ceiling as the synopsis
they came from. They are a **cache of that synopsis** rather than an editorial
note, and they are now both seeded and maintained:

- **`abh_claude_plot_max_age()`** (`claude-draft.php`) returns
  `abh_tmdb_cache_ttl()` — **90 days today, and always the same window as the
  cached fields**. The beats cannot outlive the source by construction, and
  widening the cache window in one place widens both. If the ceiling ever moves
  toward the full six months, `abh_tmdb_cache_ttl` is the single knob and this
  follows it.
- **`abh_claude_plot_source( $movie_id )`** is the one place that decides what the
  beats are reduced from — today `cf_overview`, through the `abh_claude_plot_source`
  filter. If the reducing input ever has to move (a studio press kit, a staff
  summary, a synopsis the site is licensed to hold), it is one function, and the
  staleness check, the seeder, and the draft guarantee all follow it.
- **`abh_claude_sync_plot_facts( $movie_id, $seed )`** is the shared body.
  `abh_claude_ensure_plot_facts()` (maintenance, `$seed = false`) only keeps beats
  a film already has level with its source, and is what the TMDB refresh calls
  through `abh_apply_tmdb_to_movie_post()` — so *any* refresh route, cron or the
  admin button or the scheduled single event, keeps it true.
  `abh_claude_seed_plot_facts()` (`$seed = true`) is the half that may introduce
  beats to a film that has none, and it runs wherever a writeup is about to be
  composed for one. The earliest of those is the pick itself: Compose selecting a
  film sends `source=draft` to `abh_ajax_ensure_movie()`, which seeds for that
  source and no other, behind `abh_claude_plot_seed_on_pick` and a composer check.
  **Catalog creation never distils.** A film created by the public search door, or
  by anyone only browsing, keeps an empty `cf_plot`, so a signed-out visitor
  cannot make the site spend a token — which matters here, because that handler is
  registered `wp_ajax_nopriv_`. The rest are the places a draft can start: a
  synopsis landing from TMDB (the same hook the pick uses, filtered off with
  `abh_claude_plot_seed_on_refresh` if the spend has to wait); before a draft is
  requested for a film that still has none — `abh_ajax_claude_draft()` for Compose,
  so a draft cannot go out beat-less by accident even when the pick was seeded much
  earlier, and `abh_claude_agent_draft_one()` for Auto-Draft — where a failed
  reduction leaves the draft running and Compose saying why; and `wp abh
  seed-plot-facts [--limit=<n>] [--dry-run]`, the capped backfill for a library
  that predates the seeder. Each of these is idempotent (a film already
  level with its source costs nothing), gated on Plot Facts being switched on (an
  opted-out site never spends a token here), and leaves a hand-locked `cf_plot`
  alone.
- **`abh_claude_plot_facts_stale()`** is the display half. Compose shows a
  read-only copy of the beats with the Draft box — "Plot facts in this request",
  the counterpart of the voice samples, so what the draft is told can be read
  without opening Film Facts — and says "These are behind the synopsis" next to
  it instead of letting a draft quietly work from a stale reading. The pick that
  distils them hands the same copy back in the `abh_ensure_movie` response and
  Compose drops it into the slot under the Draft button, so the beats are readable
  the moment a film is chosen rather than only once the page reloads with it. That
  copy says nothing about a Plot facts box, because the panel that holds it is not
  on the page yet; anyone who cannot compose gets an empty string. The editable
  copy stays in Film Facts, and that box remains the only place the beats are
  written.
- **Provenance.** `cf_plot_origin` records who produced the beats on file:
  `editor` when a person asked for them and could see them, `seed` when the model
  wrote them unattended. Compose labels the two differently — "distilled
  automatically, not yet read by anyone" against "written or approved by an
  editor" — and `abh_claude_draft_borrowings()` only treats an editor's beats as
  prose a draft could have copied. A refresh that re-derives a set hands it back to
  `seed`, which is the honest reading: nobody has seen those particular beats.

**`cf_plot` is carved out of the facts auto-lock, deliberately.** The facts save
handler locks every field an editor changes against TMDB refresh. That is right
for observed facts and wrong for `cf_plot`: locking it would stop the beats ever
following the synopsis, which is the §1.C obligation itself. So **`cf_plot` is
carved out of that auto-lock** in `abh_compose_save_film_facts()`. The field is
*defined* as a reduction — the reduce prompt covers only what the synopsis covers
and nothing in addition, so the beats are a function of the synopsis by
construction — and re-deriving is what keeps them honest. The product answer to
"may an editor's shaped beats be replaced by a fresh reduction?" is therefore
**yes**, and it is answered by the code rather than left open: the obligation to
keep the beats level with the synopsis is the site's, not a human's. The escape
hatch is the lock, which is the documented way to make it a human's: an editor who
wants one set kept locks `cf_plot` by hand and every refresh route honours it.

**Cost.** Re-derivation is one Haiku call per stale film, and at ceiling expiry
every maintained film re-derives. Seeding is one call per film that has none, so a
cold library of a few hundred films is a few hundred calls. That is a real bill,
which is why the whole path is opt-in rather than default-on, why the backfill is
capped per run (`--limit`, 40 by default), and why `--dry-run` exists: price it
before it is spent. Once a film is seeded, drafting it again costs nothing.

## Wired 2026-11-12 — one pass that keeps stored facts inside the ceiling

§1.C caps *caching* TMDB information at six months, and this site stores a row of
`cf_*` fields per film. A field written once when the film was created and never
touched again is exactly the shape the clause is aimed at, and it also goes
stale on its own terms: TMDB gains a trailer, a backdrop, a certification, a
digital date, and the film on our page does not move. `abh_movie_meta_from_tmdb()`
was already the single mapping and `abh_apply_tmdb_to_movie_post()` already the
single writer, but the only door to them was `wp abh refresh-tmdb`, which has no
stills step and no ceiling of its own.

`wp abh backfill-catalog` (`movie-ensure.php`) is that pass, and it reuses those
two functions rather than adding a second mapping:

- **`--dry-run`** prices a run without writing. **`--limit=<n>`** caps it.
  **`--movie=<id>`** does one film. **`--sleep=<s>`** paces the requests.
- **Facts.** Each film is refreshed through `abh_apply_tmdb_to_movie_post()`, so
  `abh_film_fact_locks` still wins, manual movies (a slug that carries no TMDB
  id) are skipped before any request, and every field in the mapping —
  trailer key/url/site/name, backdrop path/url, certification, theatrical,
  digital and physical dates, keywords, collection — lands or updates together.
- **The slug is only rewritten when it disagrees.** `abh_apply_tmdb_to_movie_post()`
  used to send `post_name` on every refresh, which handed the value to
  `wp_unique_post_slug()`: where anything else held the plain id the film
  silently became `11922-2`, moving its URL and — because the check read a suffix
  as "not a TMDB id" — dropping it out of refresh, staleness and this pass. It
  now leaves a slug that already resolves to the id alone, and
  `abh_tmdb_is_manual_movie()` reads `11922-2` the way
  `abh_tmdb_id_from_movie()` does.
- **The two stills.** `abh_movie_ensure_catalog_stills()` is what the movie page
  calls on first view (`$is_catalog ? 2 : 4`), and it stays on TMDB's CDN. Its
  memo, `abh_catalog_stills_checked`, is written *before* the request so a page
  view can never ask twice — which also means a failed or empty pull is
  remembered forever. The backfill clears that memo for films it pulls, so a
  library loaded before the stills existed fills in; `--retry-checked` is the
  deliberate version for films already marked.
- **Beats are out of scope, by the filter that exists for it.** A synopsis
  landing normally seeds `cf_plot` through `abh_claude_seed_plot_facts()`, which
  on a library of this size is one Haiku call per film that has none. The
  command closes `abh_claude_plot_seed_on_refresh` and leaves it closed:
  `wp abh seed-plot-facts` is that spend's own door, capped and dry-runnable.
  Maintenance still runs — a refresh calls `abh_claude_ensure_plot_facts()`, so
  films that already have beats stay level with their synopsis, which is the
  §1.C obligation and costs nothing on a film already at its source.

```
wp abh backfill-catalog --dry-run          # price the whole pass, write nothing
wp abh backfill-catalog --limit=50         # a batch, spaced with --sleep=0.05
wp abh backfill-catalog --skip-tmdb        # stills only, no facts requests
wp abh backfill-catalog --retry-checked    # re-ask the ones marked empty
```

What it deliberately does not touch: writeup galleries (those four stills are
staff-chosen, and a film with a writeup is not catalog), featured images (posters
are CDN paths served from `cf_poster_path`, not attachments), `cf_match_tags`
(editorial, written by a person on a pair), and `cf_production_notes` (not TMDB).

## Outstanding — for the letter, not for code

**Commercial use.** The register already notes the revenue surfaces (eBay
affiliate, disc shop, Bookshop). If the site's primary purpose is revenue for
its owner, the non-commercial terms do not apply and a commercial licence is
required. This is the largest exposure on the page and no commit fixes it.

**Third-party processing.** Drafting sends TMDB Content — director, writers,
cast, genres, countries, runtime, certification — to Anthropic on every draft.
That is pre-existing and unchanged by the drafting work; broadened facts widen
the payload, not the category. "Non-sublicensable" plus the §1.A derivative
reservation make this arguable, not obviously permitted. Anthropic's position
(processor, no training on API inputs by default) is the strong argument. Put
the question to TMDB directly.

**The ceiling on derived data is wired, and the product call is made.** See above:
beats are a cache of the synopsis, seeding and re-derivation are both in place and
tested, and an editor who wants one set kept locks `cf_plot`. What is left on this
page is the licence question, not the cadence.

**REST exposure.** `rest-api.php` republishes `cf_overview` through
`abh_rest_overview_snippet()`. If anything outside the site consumes that
endpoint, attribution has to travel with it.

## Why this is written down

Same reason as the rest of this directory: the question gets re-litigated
otherwise. The notice and the logo were wrong for an unknown length of time and
nobody noticed, because the credit block is small type in a footer-ish position
and no test asserts anything about it.
