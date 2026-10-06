# Physical media

How a film's disc editions are catalogued, kept current, and turned into news.

## The framing

The catalog exists. The clock does not.

`abh_disc` is already a post type — "Physical media" — one row per edition, parented to the
film (`abh_edition_list()`), carrying format, country, region, label, year, UPC, disc count,
and the provider that answered. There is a merge and dedupe layer that knows when two rows
are the same pressing recorded at different levels of detail (`abh_edition_is_subset()`,
`abh_edition_merge_fields()`, `abh_edition_supersede_poorer()`); a label vocabulary that parses
a label string into a brand and a kind (`abh_edition_label_brand()`, `abh_edition_label_kind()`);
and a provider registry (`abh_physical_catalogs`) that already asks four databases by title.

What an edition cannot do is **change**. It has a year and no street date, and no status at
all. Nothing can go out of print because nothing was ever recorded as in print. Every surface
the product wants — "going out of print", "back in print", "coming soon", a news feed — is a
statement about change over time. So the clock is the first thing to build, and the one thing
entirely missing.

Everything below follows from that sentence.

## What already exists

| Capability | Where |
|---|---|
| One row per edition, parented to the film | `abh_disc` CPT, `abh_edition_list()` — `discs.php` |
| Format, country, region, label, year, UPC, disc count | `abh_disc_*` meta; `disc-geo.php` |
| Merge / dedupe / supersede at differing richness | `abh_edition_*` — `discs.php` |
| Label vocabulary, hidden labels, brand and kind parsing | `abh_disc_known_labels()`, `abh_edition_label_brand()` |
| Obsolete formats flagged | `abh_edition_format_is_obsolete()` — VHS, Betamax, LaserDisc |
| Four provider databases behind one registry | `abh_physical_catalogs` — `physical-catalogs.php` |
| Orbit DVD cached catalog, `available` per handle | `abh_orbit_snapshot` table — `orbit-snapshot.php` |
| Per-film snapshot and restore of its editions | `abh_physical_claude_archive` — `physical-archive.php` |
| Member submissions, staff edits, comment import | `discs.php`, `disc-import.php` |
| Provenance on every row | `abh_disc_source` (`member`, `staff`, `facebook`, `import`), `abh_disc_provider` |
| The section on the movie page | `abh_disc_markup()` — `movie-page.php:910` |

**Missing: a status, a street date, cover art, and a feed.** Those four are the whole job.

## 1. Give the edition a clock

Two fields and a history.

**`abh_disc_status`** — one of five:

| Status | Means | Signal |
|---|---|---|
| `announced` | Pre-order open, not shipped | VS `preorder`; a dated announcement |
| `in_print` | Available from the label | Default; absent from every departure collection |
| `going_oop` | Announced to leave, still buyable | VS `going-out-of-print`, `-pl` |
| `oop` | Gone | VS `sold-out-oop`; Orbit `available = 0` |
| `back_in_print` | Reissued after being `oop` | A handle reappearing in `preorder` after an `oop` |

**`abh_disc_street_date`** — `Y-m-d`, when this pressing ships. `abh_disc_year` stays: the
year is when the *film* was made, the street date is when the *edition* lands, and they are
different questions.

**`abh_disc_status_log`** — the transitions. Not a nice-to-have: **an alert is a transition,
not a state.** A title sitting in `going-out-of-print` on the day the collection is first
imported is not news on that day. Without the log, the first sync fires 119 alerts for a
backlog nobody watched happen. The Orbit snapshot table already solves the same problem the
same way — `UNIQUE KEY handle` with `available` and `seen_at` — so this is a pattern to copy,
not invent. Record per transition: `disc_id`, `status`, `from_status`, `seen_at`, `source_origin`.

## 2. Who fills it

Ranked by what each can actually do, not by how complete it sounds.

| Source | Role | State |
|---|---|---|
| **VS / OCN Shopify** | The engine. Bulk, dated, licensed; the only source that yields *transitions* | **Not built** — register has the contract |
| **Orbit DVD** | On demand by title; the pressing no catalog lists, plus UPC and OOP facts | Built |
| **UPCitemdb / UPCMDB** | Barcode from an IMDb id; fills a sparse row | Built |
| **eBay** | Existence and second-hand price | Built, shop links off |
| **Members** | Long tail, corrections, "I own this" | Built |
| **Blu-ray.com** | **Reference link only** | Never ingested |

**On Blu-ray.com.** It is a forum with a database bolted on. There is no API and no curation,
which are two separate problems and neither is fixed by scraping harder: its rows would need
exactly the dedupe and merge this site already does itself, with none of the licence and none
of the stability. It is a good page to link a reader to and a poor thing to build on.
*Link out; do not ingest.*

## 3. The per-film catalog, made worth looking at

Today the section is a list of grey text lines (`<p class="abh-disc-main">`), ordered by
edition year, newest first (`abh_disc_query()` — no-year rows last, ties by row id). That is a
real ordering, but a year cannot tell a `coming soon` apart from a `long gone`: both are just
years. Three changes.

**Art-led rows.** Cover art on the left at a fixed aspect, the facts on the right: edition
name, format chip, label, country and region, street date, and a **status chip**. Where there
is no art, a format-tinted placeholder rather than a grey box, so a page of uncatalogued
editions still reads as a shelf.

**Order by the clock, not the year.** Coming soon by street date, then in print, then going out
of print (the urgent one), then gone. Obsolete formats — already flagged by
`abh_edition_format_is_obsolete()` — last, and set back in weight, because a 1983 VHS is
history, not a shop.

**Say what is missing.** A film with no editions should say so, and a film whose editions were
all read from one shop should say that too. This is the doctrine's fifth rule on the disc side:
a source that returns nothing must be loud.

## 4. The feed — the thing nobody else has

> Physical-media news, for the films you already care about.

This is the niche, and it composes entirely from things present: the reader's saved items
(`profile.php` follows, the `library` table), the related-film fingerprint
(`abh_movie_related_fingerprint()`), and the transitions from §1.

The feed is **changes, not releases**: a followed title going `going_oop`, a new edition
`announced`, a reissue `back_in_print`. New releases are what every label's newsletter already
does, and the labels are better at it. Departures and returns are fractured across sixty
storefronts — that is the gap.

The bell the doctrine already specifies applies here unchanged: **auto-passed items land
scheduled, never published.** The human gate is a veto, not a queue.

## 5. More Like This — what to change

The current score, from `abh_movie_related_fingerprint_score()`:

> collection 16 · director 10 · people 6 · countries 4 · genres 3 · studios 2 · same decade 1

gated on "collection, or a shared person, or genres + countries ≥ 2".

Six things are wrong with it, roughly in order of how much they cost:

1. **People are role-blind.** `people` is directors + writers + cinematography + music + cast,
   merged into one set. A shared composer scores 6, the same as a shared lead actor. Split the
   weight by role — writer 5, cinematographer 4, composer 4, cast 2 — and cap the cast, since
   `cf_cast` is a list, not a top billing.
2. **No inverse document frequency.** "Horror" is shared by hundreds of films in this catalog,
   so it is worth exactly as much as a shared producer. Every shared term should be weighted by
   how rare it is (`log( films / films_with_term )`). This is the largest quality win available
   and it needs no new data.
3. **Multiplicity beats specificity.** Three common genres outscore one rare one purely because
   there are more of them. IDF fixes this too.
4. **Boilerplate still scores.** `US` is excluded from the country set, but `Warner` is not, and
   studios are +2 each. Weight them to 1, or IDF them.
5. **No era distance.** A 1974 film and a 2019 film sharing a director sit side by side; the
   only year term is +1 for the same decade. A soft penalty for a large gap.
6. **It is global.** `abh_movie_related_ids()` does not know who is looking, though the library
   and follow tables do. Boosting directors and labels the reader has already saved is cheap and
   changes the section from plausible to personal.

For the physical feed specifically the fingerprint wants a **seventh axis: the label.**
`abh_edition_label_brand()` and `abh_edition_label_kind()` already parse a label into brand and
kind — exactly the seed for "same boutique line", which is the thing a collector actually groups
by. Two films from the VS Archive line are related in a way no genre overlap expresses.

## 6. Licensing and art

- **No affiliate links.** The TMDB commercial licence is not yet in place, so nothing is sold.
  `abh_disc_shop_links_enabled()` already returns `false`, and the eBay and Amazon disclosure
  helpers are written and dormant. The switch exists and is off; nothing here changes that.
- **Cover art is unresolved, deliberately.** TMDB posters are not disc covers. Orbit's snapshot
  *chooses not to store images*, on the grounds that the image is the shop's listing rather than
  a fact about the disc (`orbit.php`). Storing a hotlinked image URL contradicts that reasoning;
  storing no image costs the shelf its shelf-ness. Open decision, below.
- **Blu-ray.com: link only.** Above.

## 7. What to build, in order

The UI cannot lead, because every surface reads the status spine.

1. **Status, street date, and the transition log** on the edition. This is the same migration as
   the doctrine's provenance spine (schema v7), not a second one.
2. **The Shopify adapter (VS / OCN)** — the bulk source and the only producer of transitions.
   The register already carries the endpoints, the handles, the payload mapping, and the
   coverage check it must carry from its first commit.
3. **Status chips and clock ordering** on the movie page — the visible win, and it needs nothing
   but step 1.
4. **The transition alert** — out of print, back in print, coming soon.
5. **The follow-set feed** — transitions × the related fingerprint.
6. **The More Like This changes** in §5 — independent of all of the above, safe to land anytime.

## 8. Open decisions

1. **First sighting or first change?** If a film enters `going-out-of-print` because the
   collection was imported today, does that alert? *Recommendation:* no — the log exists
   precisely so a backlog stays silent and only observed transitions speak. But the first sync
   of a store a reader follows is arguably news, and that is a judgement, not a bug.
2. **Editions or films?** A film with four pressings going out of print is one alert or four?
   *Recommendation:* one, naming the label.
3. **Cover art:** hotlink a URL from the label or retailer, or no art and a format placeholder?
   The Orbit precedent says do not store a shop's image.
4. **`back_in_print`:** must a reissue be a new edition row, or can the existing row flip
   status? A reissue is usually a new pressing with a new UPC, which argues for a new row — and
   then "back in print" is a *relationship between two rows*, not a status on one.
5. **Severin** — same day as VS/OCN, or deferred until the adapter is proven on one store?
   (Still open in the register.)
