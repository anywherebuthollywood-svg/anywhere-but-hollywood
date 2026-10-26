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
| Format, country, region, label, year, UPC, catalog number, disc count | `abh_disc_*` meta; `disc-geo.php` |
| Edition role, limited run, transfer/master lineage, cut/runtime | `abh_disc_edition_type`, `abh_disc_limited`, `abh_disc_run_size`, `abh_disc_transfer`, `abh_disc_mastering`, `abh_disc_cut`, `abh_disc_runtime` |
| Merge / dedupe / supersede at differing richness | `abh_edition_*` — `discs.php` |
| Label vocabulary, hidden labels, brand and kind parsing | `abh_disc_known_labels()`, `abh_edition_label_brand()` |
| Obsolete formats flagged | `abh_edition_format_is_obsolete()` — VHS, Betamax, LaserDisc |
| Four provider databases behind one registry | `abh_physical_catalogs` — `physical-catalogs.php` |
| Orbit DVD cached catalog, `available` per handle | `abh_orbit_snapshot` table — `orbit-snapshot.php` |
| Per-film snapshot and restore of its editions | `abh_physical_claude_archive` — `physical-archive.php` |
| Member submissions, staff edits, comment import | `discs.php`, `disc-import.php` |
| Member collection, ownership, corrections, contribution credit | `collection.php`, `wp_abh_collection`, `abh_correction` |
| Provenance on every row | `abh_disc_source` (`member`, `staff`, `facebook`, `import`), `abh_disc_provider`, `abh_disc_source_url`, `abh_disc_source_name` |
| Visible verification on every row | `abh_disc_verification` (`unverified`, `verified`, `disputed`), `abh_disc_verification_url`, `abh_disc_verification_note`, `abh_disc_verified_at`, `abh_disc_verified_by` |
| The section on the movie page | `abh_disc_markup()` — `movie-page.php:910` |

**Missing: a status, a street date, cover art, and a feed.** Those four are the whole job.

## 0.1 What one row knows

The flat row is still one pressing, but it is no longer a flat set of facts. These
are the fields that make two pressings distinguishable and a claim auditable:

| Field | Meta key | Holds |
|---|---|---|
| Catalog number | `abh_disc_catalog_number` | The label's own catalog or SKU, as printed. Canonical where no barcode exists. |
| Edition role | `abh_disc_edition_type` | `original`, `reissue`, or `repackage`, or empty when not confirmed. |
| Limited edition | `abh_disc_limited` | `1` only when the release is confirmed limited; empty is not a claim that it was open. |
| Run size | `abh_disc_run_size` | Copies pressed, as an integer. Empty is a gap, not zero. |
| Transfer | `abh_disc_transfer` | The confirmed scan/restoration, in the label's words. |
| Master lineage | `abh_disc_mastering` | The confirmed master and its chain. |
| Cut | `abh_disc_cut` | The named cut, such as "Theatrical cut" or "Director's cut". |
| Runtime | `abh_disc_runtime` | Minutes for that cut. |
| Box membership | `abh_disc_set` | The set's name on every film it holds; `abh_disc_set_key` groups them by catalog number first, then barcode, then name. |
| Verification | `abh_disc_verification`, `abh_disc_verification_url`, `abh_disc_verification_note` | A person's state and the trail behind it. The state is `unverified` by default, including every row imported before this schema existed. |

A catalog number is compared with case, spaces, and punctuation set aside
(`abh_disc_catalog_key()`), but displayed as the label writes it. Two rows with
different catalog numbers are never merged, even when their label, format,
country, and year all agree; two rows with the same catalog number are one
pressing. The box key prefers a catalog number before a barcode, because a
LaserDisc or VHS box may have no barcode at all.

The verification line is on the public row, not only in the staff editor. Every
row prints its state and its source, or says **No source recorded**. The states
mean exactly what they say:

- **Unverified** — no person has checked this row. A catalog or AI result starts here.
- **Verified** — a person checked it. The verification URL or note is shown beside it.
- **Disputed** — someone found a contradiction. The note or source that disagrees is shown.

A row cannot be saved as Verified or Disputed with no trail at all: with neither
a URL nor a note, `abh_disc_verification()` keeps it Unverified rather than
printing a confident state with nothing behind it. A copy in hand is recorded as
a note ("In hand"), which is a trail even when there is no page to link.

An empty catalog number, run size, transfer, or cut is printed as nothing. The
page does not fill a gap with a confident guess, and a later year alone does not
prove a reissue. That is the difference between a database a collector can trust
and one that merely looks complete.

## 0. Where a row came from

Each edition carries three provenance keys beside its fields, written once and never
edited:

| Key | Holds | Example |
|---|---|---|
| `abh_disc_provider` | The catalog that answered | `upcmdb`, `upcitemdb`, `ebay`, `orbit`, `orbit_snapshot`, `deepseek`, `claude` |
| `abh_disc_source_url` | The page the row was read on, http(s) only | `https://www.upcitemdb.com/upc/012345678905` |
| `abh_disc_source_name` | That page's own title | `Godzilla: The Showa-Era Films Blu-ray` |

Every search leg stamps the provider on the rows it answers with, and every leg that
has a page to point at stamps that too: UPCitemdb's barcode page, an eBay item, an
Orbit product. UPCMDB is an API with no public page, so it names itself alone. The AI
leg is asked for a `source_url` per edition, and that URL is kept **only** when it is
one of the pages the hosted search actually returned for this call — a model's
plausible-looking citation is dropped rather than linked. See
`abh_claude_editions_stamp_provenance()` and `abh_claude_search_sources()`.

The first reading wins: a catalog that agrees with a row already on file fills only
what is blank, and an editor changing the year does not change the source. Both the
movie editor and Compose draw a **Source:** line on each row (name linked where there
is a page) and, after a search, a receipt above the list: *DeepSeek search read 6
pages: …* with each page linked. The discovery source is staff-facing; the public
row prints the shorter trust line described in §0.1, with the verification source
when a person recorded one and the discovery source when they did not.

That receipt is kept on the film, not only in the answer that drew it, in three meta
keys of its own: `abh_edition_search_sources` (the pages, in the provider's order),
`abh_edition_search_at`, and `abh_edition_search_provider`. Both panels read it back
when they open the film and draw the same line with the search's own date — *DeepSeek
search read 27 pages on 17 Oct 2026, 16:05: …* — so the pages read as the last search
that read any rather than as the session reading them. A later search replaces the
record when it read pages and leaves it alone when it read none. The receipt and a
row's own page are separate records on purpose: a search reads more pages than it
answers with, so the pages cannot be put back together from the rows. A search with no
film behind it — a title typed by hand in Compose — has nowhere to put one and stores
nothing. See `abh_edition_search_receipt_store()`.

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

**`abh_disc_street_date`** — `Y-m-d`, when this pressing ships. `abh_disc_year` stays, and it is
read as the edition's own release year, the one a label's listing carries and both barcode
databases already scan for while excluding the film's year; the street date adds the day the
pressing lands, which is what a coming-soon state needs and a year cannot express. See
"How two readings of one edition settle" in §2 for how a row that repeats the film's own year
instead is handled.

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
| **Claude / DeepSeek** | The films the databases come up thin on, on the button and in the daily pass | Built; one switch, off by default |
| **Blu-ray.com** | **Reference link only** | Never ingested |

### The member loop

A visitor can read the catalog without an account. An account is required to change it:
**Add an edition** is a signed-in form, and **Submit a correction** is now an account-gated,
per-row note rather than a link to the contact page. A correction is a pending
`abh_correction` post with the film as its parent and the exact disc in
`abh_correction_disc`; it is not public and it is not counted until an editor accepts it.
The review box on the correction says the order plainly: apply the change to the edition
first, then **Accept for credit**, because accepting publishes the correction and credits
the contributor but does not edit the edition itself.

`wp_abh_collection` stores one row per member and disc (`UNIQUE KEY user_disc`) with the film
id and the date added. The movie row renders **I own this** for a signed-in member and turns
into **In your collection** once claimed; the same toggle appears in the collection view. The
collection view lives under the existing gated `/library/` app at
`?view=collection`, grouped by film and ordered newest first. It is a live join against the
film and disc posts, so an edited edition is never shown from a stale shelf copy.

`?view=missing` is the contribution worklist. It reads published films with fewer than two
published editions, splits them into **No edition yet** and **Only one edition**, and links
each straight to the film's edition panel. A film still inside the same absence window the
admin queue uses is left out, because a disc that cannot exist yet is not a gap. The worklist
is cached for ten minutes and invalidated whenever an `abh_disc` is saved, trashed, restored,
or deleted.

Contribution counts are derived, not stored: published `abh_disc` rows authored by the member
with `abh_disc_source = member`, plus published `abh_correction` posts authored by the member.
The public profile prints the breakdown as **N editions · M corrections contributed to the
catalog**. A pending correction deliberately does not appear. A member edition that staff
later trashes stops counting, because the count reads published posts only.

The eBay Partner Network side was already in place: `ebay.php` builds a search link for
obsolete formats and editions older than eight years, adds `campid` and the rest of the EPN
parameters when a campaign id is saved under Settings → Writeup drafts, marks the link
`sponsored`, and prints the disclosure. That remains the out-of-print commerce path; Amazon
still handles the in-print case.

**Thin is two or fewer rows.** A film whose catalog answers with two rows or none is queued
and the admin is told, once at page creation and again in the daily refresh when UPCMDB finds
nothing. With **Physical Search Fallback** on, the daily pass runs the combined search on each of
those films once (`abh_physical_thin_fallback_pass()`): the databases, in case a catalog has
filled in since the notice went up, then the provider about what they left, which is told what
the databases answered. What comes back is merged through the catalogs' own writer, and then the
film leaves the notice when it lands above two rows, or stays there at a truer count and is
mailed about once. A queue entry someone has since filled past two rows is dropped, and one still
inside the disc window is left alone. Run it by hand from the notice's **Search these now**
button (four films a click) or `wp abh physical-thin-search [--limit=<n>] [--id=<n>]
[--dry-run]`. Off — the default, because it spends money on a schedule — thin stays a notice and
a by-hand job, and both of those runs say so rather than spending. The switch is the automatic
side only: the per-film buttons below work with it off.

**One film, on the buttons.** The **Disc editions** panel of the movie editor's Page writeup box
and the same panel on Compose offer four searches. **Search Primary Database** and **Search
backup databases** ask the catalogs alone. **Search With DeepSeek** (or Claude) asks the provider
alone, without the databases. **Search Everything** is the combined search: the catalogs, then
the provider about what they left, briefed on the rows the catalogs answered — the same path the
daily pass runs, and the only manual trigger that asks both. Each merges what comes back into the
rows on screen and stores nothing until you Update. All any of them needs is that source set up:
**Physical Search Fallback** is the automatic switch, so the buttons are live whether or not it
is on, and one is greyed out only when what it would ask is missing, with the reason in its
tooltip. A film still inside its theatrical window answers empty and spends nothing. From the
shell, the same call for one film is `wp abh physical-thin-search --id=<movie id>` — that one
does read the switch, because it is the daily pass run by hand.

**What the second opinion is told.** A draft's disc search asks the databases first and reaches the
provider only when they come up short; Search Everything and the daily pass ask both by design. In
every one of those the provider is answering an answer, and it used to be sent the film's facts and
the staff prompt and nothing else, which meant its searches went on re-finding rows already on file
and a barcode it got wrong had nothing to be checked against.
`abh_claude_physical_known_block()` writes those rows into the prompt: one line per row as the
editor summarizes it, then the disc count, the box it came in, the country and the catalog it
came from, `no barcode` where the barcode is the thing to find, and a closing line naming the
modern formats with no row at all. The block is an addition rather than a replacement. The system
prompt still asks for the separate tape and LaserDisc pass, the list is capped so a long one
cannot crowd the prompt, and the merge behind the answer still keeps the catalog's row, so a
provider that does not send one back cannot lose it. **Search With DeepSeek** asks the provider
alone, so it is not briefed: there is no catalog answer for its rows to be merged with.

**On Blu-ray.com.** It is a forum with a database bolted on. There is no API and no curation,
which are two separate problems and neither is fixed by scraping harder: its rows would need
exactly the dedupe and merge this site already does itself, with none of the licence and none
of the stability. It is a good page to link a reader to and a poor thing to build on.
*Link out; do not ingest.*

### How two readings of one edition settle

Every source above describes the same pressing differently, so the import path needs a rule for
each kind of disagreement rather than a vote. Three rules, and each one is a named function:

**A blank fills, unless geography contradicts it.** The default is belief: a provider that knows
a country, a year, a barcode, or a disc count for an edition the row on file left blank closes
that blank. Geography is the exception, because the two fields are not independent claims —
country and region describe one pressing, so a `dvd-2` on a United States row is a contradiction
rather than a second fact, and writing it would leave the row answering its own question twice.
`abh_edition_fill_guard()` holds the merge back (`abh_edition_merge_fields()` fills through it),
and it asks `abh_disc_region_fits_country()` / `abh_disc_region_fits_format()` from the
vocabulary in `disc-geo.php` — the same table the region picker and the geo warnings already
read, so a code is never valid in one place and invalid in another. Two details matter: an
*unknown* on either side fits everything, because the guard exists to catch a contradiction and
not to enforce a code, and a DVD zone never fits a Blu-ray (UHD shares the Blu-ray zones).
`abh_edition_geography_guard()` runs the same test on the way *out*, in
`abh_edition_annotate_search()`, so the editor is never offered a fill that the save would
refuse.

**A looked-up barcode is authoritative for its own edition — and only its own.** A provider row
that carries a UPC is the one row where the code is worth more than the title, because the code
names a single pressing. `abh_physical_upc_confirmed_rows()` hands each such code to
`abh_physical_catalog_upc_fields()`, which asks the saved databases in their configured order
over that code alone — a lookup by barcode is the one search that does not need the film named,
which is why a row no title search would surface can still be checked, and UPCitemdb answers on a
blank key, so a row with a code is checked even where no key is saved. Where a database answers,
its reading is the base of the merge and the provider's fields survive only in the blanks the
database left: the code is the provider's claim and the catalog is what checks it. A key the
merge does not carry at all — a provider's own note, a key of its own — stays with the row beside
it, because only the fields both readings can hold are settled by the direction of the merge.
Only the row that named the code is rewritten, so a second pressing of the same film keeps what
its own provider said, and a row with no barcode is not looked up at all: it is left exactly as
written, because an unchecked barcode is evidence, it is just not authority. Upstream of this,
`abh_edition_merge_fields()` still lets the row holding any barcode lead a merge, and
`abh_add_edition()` still keeps the row that has one when a search agrees with a row on file.

**The media year beats the theatrical year.** A row's year dates the pressing, which is what both
database legs compute: they read a year out of the listing and deliberately exclude the film's
own from that scan (`abh_upcitemdb_item_to_fields()`, `abh_upcmdb_record_to_fields()`). Excluding
one year is not enough on its own, because a product is filed under the film's name and its year:
the Criterion Showa set's title runs from 1954 to 1975, and a Universal Blu-ray of a 1962 film is
listed as "King Kong vs. Godzilla 1962". So every year a record offers — its `release_year`, its
`edition_year`, and each year in its own words — is kept only when the *format* makes it possible
(`abh_edition_format_year_floor()` / `abh_edition_year_plausible()`); no Blu-ray shipped in 1962,
so that year dates the film and not the disc, and the row keeps an empty year instead. The same
floor is what the provider leg checks: the search prompt asks for the year *this edition* was
released, not the year the film was first shown, and `abh_claude_edition_media_years()` empties
any year the format forbids rather than only one that repeats the film's, because a model
recalling a Japanese premiere says 1962 for a film the record dates 1963. A VHS carrying the
film's own year is left alone, because that year is possible. The film's year is on the film;
repeating it on every edition adds nothing, so an empty year is the better answer. The same test
holds a merge back: `abh_edition_fill_guard()` will not let a fill write a year the format could
not have been pressed at, so a 1974 film's Blu-ray cannot be handed a 1974 date by its own
provider row.

**A barcode names a product, not a string.** The same code prints as twelve digits on US
packaging and as thirteen with a leading zero on a European listing, so `760137152804` and
`0760137152804` are one Radiance Blu-ray, not two. `abh_disc_upc_key()` pads every code to
GTIN-14 before it is compared, and that one key answers both questions the site asks of a
barcode — whether a search is offering a row already on file (`abh_edition_likely_duplicate()`)
and whether two rows are one edition (`abh_edition_identity()`, and so `abh_edition_matches()`
and the reject key). The row keeps the digits it was entered with; the key is for comparison
only, so the barcode a reader is shown is the one on the box. The disc form's own duplicate check
in the browser (`dataMatch()`) pads the same way, so the form and the import agree. Padding only
adds zeros, so two different products never meet, and an EAN-8 keeps a space of its own.

## 3. The per-film catalog, made worth looking at

Today the section is a list of lines (`<p class="abh-disc-main">`), ordered by
edition year, newest first (`abh_disc_query()`). Each line is one link to a Google search: the
barcode alone when the row has one, otherwise every term printed on the row followed by the film's
title and release year, so an edition with no code still has the words that can find it. A year
cannot separate two presses of the same film, and a source that dates nothing would leave a whole
list undecided, so two things settle it. First, a row with no year is still a row with a
*format*, and a format has an earliest year it could exist at all:
`abh_disc_format_shelf_year()` files the row there —
4K 2016, Blu-ray 2006, DVD 1997, and the three tape-and-disc formats that shared a shelf
nudged to VHS 1980, Betamax 1979, LaserDisc 1978, none of them earlier than
`abh_edition_format_year_floor()` says they could be. So an undated Blu-ray reads above a
1997 LaserDisc and an undated 4K above a 1998 tape, because neither could be that old; a
format is never filed behind a year it predates. Second, within one year the format decides
— `abh_disc_format_rank()`, 4K UHD, Blu-ray, DVD, VHS, Betamax, LaserDisc, then anything
else — with a dated row ahead of one whose year had to be guessed. `abh_edition_shelf_order()`
compares the two, and the grouped summary beside the list reads through it too, the newest
row breaking what is left of a tie. That is a real ordering, but a year still cannot tell a
`coming soon` apart from a `long gone`: both are just years. Three changes.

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

### Box sets

A box is one object sold once and holding fifteen films, and every one of those films should be
able to say so. The row stays what it has always been — **one row per edition, parented to the
film** — and a box is a marker on the rows rather than a shared row with a list of films on it.
That choice is the whole design: `post_parent` stays true, so the per-film list, the counts, the
filters, the permissions and the cache purges all keep working without knowing a box exists. A
shared row with films attached would have broken every one of them.

**`abh_disc_set`** — the box's name, `Godzilla: The Showa-Era Films`. Trimmed, inner runs of
space closed up, cut to `abh_disc_set_max()` (120), and a placeholder (`Unknown`, `N/A`, `TBD`)
is not a name — `abh_disc_set_name()` decides that once, so the field, the member form and the
import path cannot disagree.

**`abh_disc_set_key`** — what makes two rows one box, because a name typed on fifteen films will
drift. It keys on the box's own barcode, through the same padding every other barcode here uses
(`abh_disc_upc_key()`), so the UPC-A on one page and the EAN-13 on the next are one set:
`upc:00715515236416`. A box nobody barcoded falls back to its name (`name:the-fury-box`), and a
row with no name has no key at all. Territory variants stay distinct sets, which is the same rule
the editions themselves follow.

**A database that files a box names it.** Neither catalog can be asked which box a film is in, but
both can be asked about a barcode, and a box's barcode answers with the box's own product name:
`715515236416` is "Godzilla: The Showa-Era Films 1954-1975 (Criterion Collection)", whose
description counts eight discs. `abh_disc_set_from_product()` reads that name into `set`, after
`abh_disc_product_bare_title()` takes off the shop's brackets and trailing format words. Two
things keep a single film from being read as a box holding itself: the bare title has to differ
from the film's own title (compared through `abh_disc_title_key()`, so "vs." and "Vs" agree), and
what is left has to read like a box — a collection, an anthology, a run of films, or a
description that calls itself a set. A disc count alone is not enough, because a single film is
sold as a two-disc edition, and naming that as a set would put a phantom box on the film's own
page. The same title is what makes the year wrong, which is why the two rules are read together:
the box's title spans 1954 to 1975 and neither year dates the pressing.

**Editing one row edits the set.** `abh_disc_update()` reads the key before it writes, and after
the write `abh_disc_set_sync()` walks the siblings — by the new key *and* the previous one, so a
rename or a cleared name still reaches the rows that carried the old one — and applies the edited
values to each. Correcting the year on the King Kong vs. Godzilla row corrects it on all fifteen.
Clearing the name takes the set apart: the rows stay, without their marker, as the standalone
pressings they also are. The member form has no field for the set and so preserves whatever is
already on the row rather than blanking it.

**Putting it on the other films.** `abh_edition_share( $disc_id, $film_ids )` clones the row onto
each film, skipping any film that already carries it (a barcode match, so re-running is safe),
and refuses a row with no set name — there is nothing to share. From the shell:
`wp abh edition-share <disc id> <movie id>...`.

**The search is asked for it.** The disc search's prompt carries `set` in its JSON shape, and one
instruction behind it: when a box holds the film and no separate disc of the film exists, return
the box as a row, with the box's own format, label, year, country and barcode, and its title in
`set`. A name that comes back survives the panel's merge and `abh_disc_sanitize_fields()`, so a
search can create the row that `edition-share` then spreads, instead of the row landing as one
more single-film pressing. The merge is the part that had to be taught: the panel knows the
fields it writes, and a field outside that list is dropped between the answer and the input, so
`set` is in the same five lists as `label` and `upc` — fill, read, empty-check, diff labels, and
the blanks a kept row fills from the search.
Asked about King Kong vs. Godzilla before the change, the model returned Criterion's 2019 US
release as a plain DVD carrying `715515235914`, which is When We Were Kings; asked again with
`set` in the shape it returns a Blu-ray from Image Entertainment, United States, 2019, barcode
`715515236416`, `set` reading `Godzilla: The Showa-Era Films, 1954–1975`, and UPCitemdb agrees
that code is the set. A barcode that arrives without a listing behind it is still worth one
lookup, because a set row that is wrong is wrong on every film it is shared to.

**On the page** the row reads `Part of Godzilla: The Showa-Era Films` in a `.abh-disc-set` line
above the facts, which is the one thing a reader needs from a box: that this pressing is not the
film on its own.

The Criterion Godzilla set is the case that motivated it — fifteen films, one box, one row each.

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

The score this section opened with, from `abh_movie_related_fingerprint_score()`:

> collection 16 · director 10 · people 6 · countries 4 · genres 3 · studios 2 · same decade 1

gated on "collection, or a shared person, or genres + countries ≥ 2".

Six things were wrong with it, roughly in order of how much they cost:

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

### What shipped

Items 1 to 4 are fixed in `fb-visit.php`. Every shared term is now weighted by how rare it is
across the candidate corpus — `log( (films + 1) / (films_with_term + 1) )`, normalised to 0–1 —
and `people` was split back into the roles it was flattening:

> director 14 · writer 8 · cinematographer 5 · composer 5 · cast 5 · countries 5 · genres 4
> · studios 3 · franchise 24 flat

Cast keeps a −14% decay per billing position, because `cf_cast` is a list and the lead is not
the sixth-billed player.

One number does most of the work. The corpus is **212 films** — 335 are published, 212 carry
editorial copy — and inside it `drama` is carried by 93 films (`idf 0.15`), `science fiction`
by 58 (`0.24`), `US` by 116 (`0.11`), while the rarest director sits at `0.74`. So three shared
common genres plus a shared country now sum to about 3 where a shared director is worth about
11. That closes items 2 and 3 together, and multiplicity can no longer beat specificity.

Across all 212 films, against the flat weights:

| | flat | IDF |
|---|---|---|
| genre-only outranked every strong match | 12 (18% of 66 eligible) | 4 (6%) |
| top 6 slots sharing a strong signal | 75 / 396 | 83 / 396 |

Slot 1 flipped from a genre-only neighbour to a real match on 12 films. The clearest is
`Alphaville → King Lear`: the old code gave a shared **director** (10 points) less than three
shared genres plus country plus decade (14 points). `Lost Highway → The City of Lost Children`
is item 1 — both are Badalamenti scores, and a shared composer used to be worth exactly what a
shared bit-part actor was worth.

Two honest corrections. **Item 4 barely applied here.** In a boutique catalog the busiest studio
is The Cannon Group at 6 of 212 films (`idf 0.64`), so there was no `Warner`-shaped boilerplate
to deflate — the studio axis turns out to be unusually informative, and IDF lets it be. And
**146 of the 212 films have no strong match in the catalog at all**, so their six slots are
necessarily genre and era neighbours. That is the corpus, not the scorer.

Cost is unchanged in shape: one bulk `update_meta_cache()` primes the candidates, each fingerprint is
built once and reused for both the statistics and the scoring, and `abh_movie_related_ids()` still
runs in about 20 ms — 24 ms warm against the 320-film local corpus, ~14 ms per row across all 328
published films on live.

#### The on-site filter was running after the cut

One more defect surfaced on *The Company of Wolves*. `abh_movie_related_ids()` sliced the ranked
list to the number of slots still open **before** `$push` checked
`abh_claude_related_is_on_site()`. Off-site candidates therefore burned slots: the row walked a
top six that included them, `$push` dropped the off-site ids, and the row fell through to the
**recency fallback** — the newest films in the catalog — while a ranked on-site film sat one place
below the cut.

That is not a corner case. Across the corpus, **116 of the 200 films that produce any ranked
candidate lose at least one slot this way, 179 slots in total**, and four films lose four of their
six. *The Company of Wolves* is the readable example: the sixth card was *BlackBerry (2023)* — the
newest film in the catalog — shown ahead of the seventh-ranked on-site film, while the film that
actually wasted the slot, *A Dark Song (2016)*, is off-site by one country and two genres.

The fix over-fetches the ranked list (`remaining × 4`, floor 24) and lets `$push` — which already
enforces on-site, dedupe and the cap — decide when to stop. Every candidate is fingerprinted and
scored regardless, so the extra ids are an array copy, not a query. *The Company of Wolves* now
ends on *The Lair of the White Worm (1988)* instead of *BlackBerry*.

#### The recency fallback was the bug

Fixing the slot accounting left the fallback itself in place, and the fallback was doing more damage
than the off-site ids were. `abh_movie_related_ids()` ended with a second query — `post_date DESC`,
the newest films in the catalog — for whatever the scorer did not fill. *Persona* (1966) is the case
that named it: the scorer returns four films and stops, and the fallback answered with *Basket Case*,
*Meatballs 4: To the Rescue*, *Kung Fu Hustle* and *Roadgames* — four of nine slots, none of which
shares a single axis with a 1966 Swedish drama. *Persona* and *Meatballs 4* score exactly **0**
against each other. The pair was never a match; it was the calendar.

The fallback is deleted, not tuned. Nothing in the ranking path reads `post_date` now, and the row is
built from two tiers:

- **related** — passes the gate (a shared collection, a shared person, or genres + countries ≥ 2) and
  scores at least 1.
- **near** — shares at least one axis but fails the gate.

`abh_movie_related_ids()` walks `related`, then `near`, and `$push` decides the rest (on-site, dedupe,
cap). A row that cannot be filled from those two tiers stays short: an honest gap beats a film the
page has nothing to do with. Curated ids still come first, untouched.

Both tiers are ordered by the same affinity score, so a neighbour's position is decided by how much
it shares rather than by when the writeup was published. The score is now computed for gated and
ungated pairs alike; `abh_movie_related_fingerprint_score()` is still the place where a failed gate
becomes zero, which keeps the taste row's `>= 1` filter meaning what it says.

**Item 5 lands with it.** Weak axes — genres, countries, studios, cast — are damped by the year gap,
`max(0.4, 1 − 0.02 × years)`, so a shared country and genre across half a century is worth 40% of the
same pair two years apart. Strong axes (collection, director, writer, cinematographer, composer) are
left undamped: a shared director across forty years is still a shared director. Where the old code
broke the remaining ties on post date, it now breaks them on release-year distance and then on id,
which is stable across requests.

On live, *Persona* reads *The Unbearable Lightness of Being*, *Force Majeure*, *Border*, *Häxan*,
*Daisies*, *Marketa Lazarová*, *Children of the Damned*, *The Umbrellas of Cherbourg*, *Three in the
Attic*. Five of the nine are 1964–1968 and a sixth is *Häxan*; *Meatballs 4* is gone. *My Life as a
Dog*, ranked second, is correctly absent — it is off-site. *Meatballs 4* itself keeps one gated
neighbour (*Meatballs III: Summer Job*) and fills the rest from 1990s films that share an axis, which
is what a weak film in a small corpus is supposed to look like.

The short-row rule never fires on the current corpus: all 328 published films fill nine slots from the
two tiers, so what changed here is not a shorter row but a swapped one — four calendar picks replaced
by neighbours. The rule is what keeps that true as the catalog grows, and it is what the tests pin.
Two checks in `tests/fb-visit.spec.js` drive `tests/support/related.php`: a synthetic corpus where the
stranger is also the newest post must not appear in the row, and a sample of real rows where every card
must be curated, `related`, or `near`. Across 11 sampled rows (99 cards) 22 come from the near tier and
none from anywhere else, so the second tier carries real weight rather than sitting unused.

#### What the scorer still cannot see

*The Company of Wolves* is also a good test of the remaining limit. *Ninja III: The Domination
(1984)* ranks second behind *Lifeforce (1985)*:

> `4 × idf(horror) + 4 × idf(fantasy) + 3 × idf(the cannon group) + decade`
> `= 1.99 + 2.00 + 1.00 = 4.99`

Both are Cannon Group British horror-fantasy from the early 80s, which is exactly the axis a
collector groups by — but *Ninja III* shares nothing else with *The Company of Wolves*, and one
shared boutique studio (`idf 0.67`) is worth about two shared common genres. The scorer is a
term-vector match with no vocabulary for tone or subgenre, so a Cannon ninja film and a Cannon
Angela Carter adaptation sit the same distance from the source. Studios are left alone here because
item 4 found the boutique studio axis unusually informative; the honest fix is the tone axis, not a
smaller studio weight. Era distance no longer contributes to that gap — both films are 1984–85 — but
it does not close it either.

### Still open

Item 6 (**personalisation**) is untouched, and item 5 is only half shipped: the *distance* between
two years is now priced, but the scorer still has no vocabulary for tone, so two films from the same
year and the same three genres remain interchangeable however different they feel.

Floats are what let this work at all — the old integer ties were exactly what left post date deciding
the running order, and dropping post date without a replacement tie-break would have made the order
unstable between two requests instead. Release-year distance is that replacement.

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
