# Taste

What a member's own history says they will like next.

## The framing

The site already knows two things it never puts together.

It knows what a member did: `abh_library` holds a loved flag, a watch state, the
viewings logged against a film and the notes kept beside it, and the comments
table holds what they said in public. It also knows what *similar* means — the
fingerprint score behind "More Like This" compares genres, directors, writers,
cinematography, music, cast, studios, collection, country and decade, and
weights each shared term by how rare it is in the catalog.

Taste is not a new model. It is that existing score, applied to a member instead
of to one film: score the catalog against the films they chose, weighted by how
hard they chose them, and show what comes top with the reason attached.

## What already exists

| Piece | Where |
|---|---|
| Loved flag, watch state, viewings, notes | `abh_library`, `abh_library_viewings` (library-store.php) |
| Public comments on films | `wp_comments`, plus the site's own approval and sorting layers |
| Film fingerprint and similarity score | `abh_movie_related_fingerprint()`, `abh_movie_related_df()`, `abh_movie_related_fingerprint_score()` (fb-visit.php) |
| The catalog / writeup distinction | `abh_movie_is_catalog()`, `abh_movie_has_writeup()`, `abh_writeup_is_draft()`, `abh_writeup_is_held()` (editorial.php) |
| Ranker, payload, row, route | `taste.php` |

## The signals

Weights live in `abh_taste_weights()` so they are read in one place.

| Signal | Weight | Why this weight |
|---|---|---|
| Loved | +1.50 | The one explicit statement of taste. |
| Saved, not yet seen | +0.50 | A stated intention — the cheapest thing a shelf can hold. |
| Seen, not loved | +0.80, plus up to +0.45 for obscurity | The behaviour that says which shelf they reach for. See below. |
| Each viewing beyond the first | +0.12, cap +0.36 | A rewatch is a return visit. |
| Each public comment on the film | +0.25, cap +0.50 | Engagement in public. |
| A private note on the film | up to +0.60 | Writing about a film is engagement; the *weight* is all the score reads. |

Nothing is negative. The site dropped star scores, so a member has no way to say
they disliked a film beyond taking it off the shelf or hiding it from picks, and
both of those keep the film out of the pool rather than pushing its neighbours
down.

### Watched, and how obscure the film was

Seeing a film is a statement of taste even when it was not enjoyed. Someone who
sits through a film nobody has voted on is telling the row where to look, and
they are telling it louder than someone who sat through a famous one. So the
weight of a viewing is scaled by the film's obscurity:
`abh_taste_watched_weight()` adds `watched_obscure` × `abh_taste_obscurity()` to
a base of `watched`.

Obscurity comes from the TMDB vote count already stored on every film page
(`cf_vote_count`), read on a log scale calibrated on this catalog: a quarter of
the films sit under 33 votes, the median is 144, and the top tenth is above
1,900. Ten thousand votes is where a film stops reading as obscure. A film with
no vote count falls back to 0.7 if an editor filed it under Cult and 0.5
otherwise. The range a viewing can be worth is 0.80 (mainstream) to 1.25
(nobody has voted on it) — always under a love, always over a wish.

Weight alone would not carry this far enough, because seeds are the six films
the ranking is built from: a member with six hearts would fill all six with loved
films and their seeking would never seed anything. `abh_taste_seed_ids()` keeps
two of the six seats for films seen and never hearted, so the films that were
only watched are always at the table.

The seats are filled strongest first, and a tie goes to the lower id — the same
tie-break the row uses everywhere else, stated once in `abh_taste_profile()`
rather than inherited from the sort. It has to be stated: one real shelf holds
eighty-three films at exactly 1.5, PHP 7 does not sort stably, and `arsort()` was
handing the four love seats to an arbitrary four of them. A save that had nothing
to do with those films reshuffled the seeds, and with them every reason sentence
naming them and the whole row. Equally weighted films are now ordered by id, so
the row built an hour ago is the row built now.

A note and a comment can only add to a positive weight: writing about a film does
not change what the member did with it.

## The privacy rule

The private note is the one piece of member data on this site that was never
meant to be read by anyone else. It is allowed to do two things:

1. **Move its own film's weight.** A film with a note counts for more than the
   same film without one.
2. **Raise a term the member names in writing**, but only if that term is one
   the catalog already uses — a genre, a country — and only for films they gave
   weight to. A note about "a rainy Sunday giallo" raises horror or thriller only
   if a film they loved carries those genres. Words the catalog has never heard
   of are ignored rather than guessed at.

It is not allowed to do anything else. Concretely:

- `abh_taste_item_payload()` is a field whitelist: id, title, year, tmdb, url,
  poster, writeup, score, reason, reasons. Notes are not in it, and a new signal
  cannot join the payload by accident. `tmdb` is the film's TMDB id
  (`cf_tmdb_id`, or the numeric post slug when that is how the film was stored),
  never an arbitrary slug. `writeup` means "a reader can open one
  today" — it is `false` for a film whose writeup is a draft or held, so a
  catalog film is never advertised as something to read.
- The cache stores that payload and nothing else.
- `abh_taste_recommend()` refuses any user id but the current one, so the REST
  route has no user parameter to point somewhere else, and the row renders
  nothing on a profile its owner is not looking at.
- Reasons name public facts only: the film they loved, the film they watched,
  the genre their liked films share. No note is quoted, paraphrased or
  summarised, and the note's length is never shown.

The rule the tests enforce is blunt: a token planted in the note during seeding
must appear nowhere in the page HTML or the REST body.

## How the ranking works

1. **Seeds.** Six films, two of them seen and never hearted and the rest loved or
   saved (see `abh_taste_seed_ids()`), each carrying its weight.
2. **The pool.** Every published film not already in the member's library — with
   or without a writeup. A catalog film has a page (the pressings, the search
   entry, the film behind a library row), so it is a page worth opening; the only
   gate left is that the page has a *face*: a poster the card can show, or a
   writeup to read. A film whose writeup is still a draft or held for a date is in
   the pool too, because the film page is public either way and only the writeup
   is waiting — and what is recommended is the page, never the prose: the url is
   the bare permalink and `writeup` is `false`, so nothing in the row points at
   a writeup a reader cannot open. Draft prose reaches a browser only under
   `?abh_preview=1`, and only for someone who can compose (`abh_movie_previewing()`).
3. **The score.** Each candidate is scored against each seed with the existing
   fingerprint score, multiplied by the seed's weight. Extra seeds still count,
   but only a quarter then a sixteenth of the best match, so a film that is a
   little like every love — *Amour* (2012) is the shape — cannot pile six modest
   scores into first place. Shared match-tags stop adding after two, so a densely
   tagged page does not outweigh a neighbour with a shorter list. Candidates with
   nothing in common with any seed are dropped before scoring, which keeps the
   idf pass off the whole catalog. A pick already shown is not filled again.
4. **The nudge.** A small bonus (0.60 per point, capped at 4) for genres and
   countries the member's history — and their writing — keeps returning to.
5. **The reason.** The seed that contributed most, named with the fact that
   earned it ("Because you loved The Cremator (1969)", "Because you watched
   Angel (1984)"). Nothing is subtracted: the site has no dislike to subtract.
6. **The top-up.** When the catalog cannot fill the row, the last seats come
   from TMDB. `abh_taste_tmdb_backfill()` asks TMDB what is similar to up to
   sixteen of the member's own films, mints a page for what it finds, and gives
   the find the same sentence a catalog pick gets — the seed that surfaced it.
   That sentence is a claim about the member's taste, so the find has to clear
   `abh_taste_backfill_relates()` before it costs a tile: the catalog's own test
   (a shared collection, one shared person in any credit, or two shared terms
   across genres and countries), read on the fingerprint of the minted page.
   TMDB's list is a guess — its `recommendations` for a 2007 American comedy
   will offer a 1991 Yugoslav one, and `similar` is looser still — and one
   shared genre is not a relationship. A find that fails the test costs a
   payload and returns nothing, so the search allowance reaches deeper than the
   row is short.

A writeup earns a film nothing in the score. It settles a dead heat: two films
with the same fingerprint and the same seed weight put the one with a writeup to
read first. Of the 473 films in the catalog, 249 carry a writeup a reader can
open today, 74 have one still in the draft pile or held for a date, and 150 have
none at all — and the row mixes all three, which is the point. A member who loves
a disc-only film should see its neighbours, not only its better-documented ones.

The result is cached in a transient keyed by member and validated against a hash
of every library row, its viewing count, every comment, and a stamp of the
published catalog (film count and latest `post_modified_gmt`). A heart, a second
viewing, a new note, or a newly published film invalidates the row without any
save hook having to remember to do it. A change that touches only post meta, such
as a writeup leaving draft, waits for the twelve-hour transient.

The profile lede counts library films once. A film that is both loved and watched
is one film, not two.

## What a pick has to be

The pool is the catalog, but not all of it. `abh_taste_fits_site()` asks one
question of each film — could this be a pick on *this* site? — and answers it
from the film page, in this order:

| Reading | What it settles |
|---|---|
| `abh_taste_has_major_studio()` | `cf_production_companies` naming a major studio, with an English or unrecorded language, is Hollywood, and Hollywood is not a pick. An English film whose official site is a major studio's own domain counts the same way once the budget reaches $10M — *The Book of Henry* is Sidney Kimmel on the company line and Focus Features on the URL. Searchlight and Sony Classics stay out of that host list. Wayfarer is on the studio list so a Disney+ original like *Clouds* cannot pose as an independent. Martin Bregman is the same for a Universal comedy like *Real Men* that TMDB files only under the producer shingle. |
| `abh_taste_is_tv_centered()` | A Hallmark Channel or Hallmark Movies & Mysteries host, or Hallmark on the company line, is television — *The Good Witch's Wonder* has a blank company line and that URL. MarVista and Front Street Pictures are the same mill: *¿Quieres ser mi hijo?* is a ViX rom-com with no TV Movie genre, and *Surprised by Love* is a Hallmark telefilm that adds Comedy so it is not a movie-of-the-week. MTV Films / MTV Entertainment is the same house: *Jackass: The Lost Tapes* is leftover series footage with no Paramount on the company line. Hungarian MTV (Werckmeister Harmonies) is not. A PBS telefilm is not. |
| `abh_taste_is_event_recording()` | Wrestling cards, concert tapes, stand-up specials, live Q&A recordings, and stunt-show tapes are not pictures. *Sold Out: A Threevening with Kevin Smith* is Comedy/Documentary with "Q&A" in the overview and "evening with" in the title. *Nitro Circus: The Movie* is Comedy/Documentary with a `Stunt` keyword; a comedy documentary that is not a live tape (*Call Me Lucky*) still qualifies. |
| Staff categories | International, Independent or Cult on the film settles it either way, before any heuristic runs. |
| Country | A non-US production country is world cinema's ordinary evidence. |
| Language | Anything but English qualifies on its own. |
| Keywords | `cult`, `exploitation`, `grindhouse`, `giallo`, `midnight movie`, `b movie`, or independent/indie wording. |

### A co-producer is not a passport

The country reading has one hole in it, and the hole has a Hollywood film in it.
*Scott Pilgrim vs. the World* is a Universal picture: US origin, English, 9,018
votes — and it reached the pool, because `cf_production_countries` lists Japan
and the United Kingdom beside the United States (dentsu put money in, Big Talk
made it) and Universal is a distributor rather than a production company, so
neither the country reading nor the studio reading objected. The same route let
*The Grand Budapest Hotel*, *Midnight in Paris*, *Resident Evil* and *Teenage
Mutant Ninja Turtles III* in.

So the origin country is now read too, and it is what separates a partner from a
passport. When the United States is the *whole* of `cf_origin_country`, the other
countries are financing rather than authorship, and the film has to qualify the
way any other American picture does: a staff category, or a keyword. A film whose
origin list carries a second country — *Smilla's Sense of Snow* (DK, US),
*Careful* (CA, US) — keeps the ordinary reading, because there the co-production
is real.

The exception is obscurity, and it is deliberate: under
`ABH_TASTE_COPRO_OBSCURITY` (0.5 on the same scale a viewing is weighted by,
which is a hundred votes) the credit still stands. A film that few people have
voted on has not had the chance to be mainstream, so *House of Cards* (83 votes),
*Melody in Love* (5) and *ABSOLUTE CINEMA* (1) stay in the pool while
*Scott Pilgrim* does not. Of the 881 published films, 703 fit; six of the nine
US-origin co-productions that used to enter on the credit no longer do.

The escape hatch is editorial rather than algorithmic: an editor who wants a US
picture in the row files it under Cult or Independent, and the staff category
wins before the origin reading is reached. *Night on Earth* — Jarmusch, 1,109
votes, Japanese financing, US origin — is out of the pool today for exactly that
reason, and one category puts it back.

## Surfaces

| Surface | Where | Who |
|---|---|---|
| "Picked for you" row | `abh_profile_render()` on the owner's profile | the member |
| `[abh_taste limit="6"]` | any page or post | the member |
| `GET /wp-json/abh/v1/taste?limit=&fresh=1` | REST, `abh/v1` | the member, nonce-authenticated |
| "Conjure" tab | `/library/?view=conjure` — relevance first, taste to break a tie | the member |
| "Conjure" modal | the header link on every page, and a film page's vibe pills | the member |

A cookie-authenticated REST call needs the `wp_rest` nonce; the row publishes it
in `data-rest-nonce` for exactly that reason. Without it WordPress treats the
call as anonymous and the route answers 401 even for the signed-in owner.

Because the row is owner-only it must never sit behind a page cache shared with
other visitors. Logged-in profiles are not page-cached, which is what makes the
row safe today; caching the profile page for members would turn this from a
privacy-preserving list into a leak.

## Conjure

The Conjure tab on the library (`?view=conjure`) is the one other surface that
reads taste, and it reads it the same way. Its pool is the member's own shelf —
Watched and Someday — and never Next Up: a queued film is already the answer to
"what next", so handing it back would be the tool repeating the member instead
of casting for them. `abh_conjure_shelf_sql()` is that rule stated once, read by
both queries that need it: the picker, and the vibe pills the tab offers. Pills
come from the pool for the same reason — a pill nothing on the shelf can answer
is a dead end. Availability, already-seen, the Serious/Funny and scare sliders, and the year
range all narrow that pool before the pills are built, so the orbit only
speaks for films a cast could still hand back.

Drawing from the shelf rather than from the catalog is also what keeps a conjure
world cinema and cult. The catalog carries pages a disc scan minted — *Meet Joe
Black*, *The Green Mile* — which exist because a barcode was read, not because
the site means them; on a shelf they can only turn up when the member put them
there.

A mood pill decides the row: films are ordered by how many of the picked pills
they hit. Where two films hit the same number, `abh_taste_score_ids()` — the same
scorer the Picks row is built from — breaks the tie, so a conjure leans the way a
recommendation does instead of falling back to the newest id. The modal also
carries three sliders: Serious → Funny, Not scary at all → Very scary,
and a year range. Reset returns those three to no lean and the full date span,
without touching availability. The middle of each lean is no lean; the full date span (1895
through this calendar year) is a no-op. The ends of the leans rank (and at the
extremes drop) by how the film's genres and keywords read on that axis. A
narrowed year range keeps only films whose release year sits inside it (an
undated film drops once the thumbs move) — and they cut the pill pool first
so a Funny lean does not still offer a pill only a grave film can answer. A film the member's
taste cannot reach keeps a score of zero and sorts below one it can. A film pinned
as the starting point (`from`) still comes back when it is off the shelf, or when
it sits on Next Up: that is the member's ask, not the tool's suggestion, so it
answers from the catalog instead of vanishing for want of a journal row.

### Two doors, one tool

The tool is reachable from the library page (`?view=conjure`) and from the header
link that every page carries. The header link used to be a navigation; for a
signed-in member it now opens the same tool in a modal, and it keeps its `href`
for everyone else, so a guest still lands on the page the link promises.

Both doors print the same markup and bind it with the same function
(`abhConjureBind`), and the modal's panel is fetched from
`abh_library_conjure_panel`, which is `abh_library_conjure_markup()` and nothing
else. There is one copy of the tool in the codebase, so the pills, the pool rule
and the casting cannot drift into two behaviours that look alike. The modal keeps
its bound tool between opens: a second open adds what the click carried instead
of reprinting the section, which also means the mood picked the first time is
still there when the modal comes back.

A mood reaches the tool two ways, because only one of the doors has an address of
its own. The page reads `?mood=` and `?label=` off the URL and rewrites the
address once it has used them; the modal reads the same two parameters off the
anchor that opened it — a film page's vibe pill carries them — and appends the
mood as one more active pill. That is why the film pages' pills carry
`data-abh-open-conjure`: the pill is the same link it always was, and the script
turns the click into a mood rather than a trip to another page.

## A pick whose film lost its page

The row is cached for twelve hours, so a film can be trashed after it was
recommended and leave a tile pointing at an address that now answers 404. That is
how a member ends up clicking a Pick with no catalog entry behind it — a tile is
a promise about a page, and the promise is only as fresh as the cache.

The tile therefore reads the post at render time instead of trusting the payload,
which holds what the film *was*, not what it is. A film that is no longer
published arrives with `data-abh-mint="<tmdb>"` on its links and the
`is-picks-gone` class on the tile, and a click calls the same `abh_ensure_movie`
door the header search uses: the entry is minted, and the answer's `url` is where
the browser goes. `abh_ensure_movie_page_from_tmdb()` untrashes a trashed film for
the same reason — asking for it by TMDB id is the member's ask, and handing back
an id whose permalink is a 404 is not an answer. Every other status is an
editorial state in progress (a film being composed) and is left alone. The `href`
stays where it was, so a reader without the script still asks the server for the
film rather than landing on nothing.

Nothing mints on render: a row of six picks mints nothing until one of them is
clicked, which is what keeps a stale cache from quietly rebuilding films the site
has decided not to carry.

## Saving a pick, and clearing it

Every tile carries four slots: the **✕**, a bookmark, *Watched*, and *Watched,
loved it!*. The bookmark is one save with one destination: **Someday Stack**. It
used to open a menu onto Next Up as well, and that was one hope too many — Next
Up is the short queue a member fills by hand for the evening they are planning,
so a shelf that quietly took one of those seats would be ordering someone else's
night. A pick is a film worth keeping in mind, which is what the stack is for.
The ✕ takes the leftmost slot: it used to float over the top-right corner of the
poster, where a thumb already on the row's controls had to travel to it, and
where it was the only control that did not answer the keyboard the way the rest
of the row does.

A save takes the film off the row, because a film that is in the journal is no
longer a pick, and the seat it leaves is filled from the reserve so the row is
still six. The shelves below the row are the honest record of where it went: a
save on the library page re-renders the page, and in the picks modal the row
takes the tile out and remembers the move in the tab's snapshot.

The row carries the circle CSS and the tooltips that name each control with it
(`abh_library_icon_css()`, the same rules the writeup cards use). The modal opens
from the header on every page, while the footer block that styles a card's icon
buttons only prints on the pages that draw a card — so without this the icons
would still draw, because the row pins its own size and colour, and their tips
would stay an unpositioned span at the button's `font-size:0` and never appear.
The tab's snapshot is markup only: the desk it is taken from also holds the row's
`<style>`, and saving that would let a tab repaint the row with the CSS of the day
it was saved. Markup alone means the CSS has to come from the page it lands on,
so the footer block that prints the modal prints the row's stylesheet too — once
per page, skipped where the row has already drawn it. Without that a film page,
which draws no row of its own, opened a card with the heading and nothing under
it: the tiles had collapsed to zero width and their names were painted `#2A4657`
on the modal's `#13202a`. A snapshot still carrying the retired Next Up button or
its menu is dropped rather than replayed, since this script has no handler for
either.

A snapshot is also the row a tab last saw, and nothing tells a tab what the
journal learned since: a film saved to the Someday Stack from a phone, or from
the second tab left open on a desktop, leaves its tile standing, and replaying
the row brought a shelved film back as a recommendation. So the tiles a snapshot
is holding are named to the server before the desk is bound
(`abh_taste_stale_ids()`, answered by the topup route as `drop`), and the ones
the row would not send now — in the journal, hidden, or no longer fitting the
site — are taken off the row and the reserve, the seat is refilled, and the
snapshot is written back without them. A film whose page is gone is left alone:
that tile is minted on the way through.

The ✕ is the other kind of click. It hides the film from the row for good —
`abh_taste_hide()` appends it to the member's hidden meta, and every row build
skips hidden films whether it is served from the cache or built fresh. It writes
nothing to the journal, because a pick that was cleared was never saved. That is
why it has no way back, and why the row is the only place it appears: hiding and
saving are different promises, and a shelf is the wrong place to make the first
one.

## What it does not do

- **No cold start.** A member with no library gets an empty row, not a bestseller
  list. A recommendation that is not about them is not a recommendation; if a
  starter row is wanted, it should be built and labelled as something else.
- **No collaborative filtering.** "People who liked this also liked" is a
  different product with a different privacy question — it needs other members'
  behaviour, and the site has no consent story for that. Taste reads only the
  member's own history.
- **TMDB, and only to top a row up.** Nothing the ranking scores calls out: the
  pool, the fingerprints and the reasons are meta already stored on the film.
  The one exception is a row the catalog cannot fill, where
  `abh_taste_tmdb_backfill()` reads TMDB's similar lists and mints the pages it
  finds — held to the relation gate above, one look per candidate, and its
  payloads cached for twelve hours.
- **No learning from clicks.** Opening a recommendation does not feed back into
  the ranking yet; that needs a decision about retention first.
- **No site-wide pool cache.** The pool is fingerprinted per cold read. With 470
  candidates that is ~110ms; a shared cache keyed by the pool's own signature is
  the obvious next step if the catalog grows an order of magnitude.
- **No tuning UI.** The weights are constants in code, on purpose: a knob nobody
  has calibrated is worse than a weight someone can read and change in review.

## Testing

`tests/taste.spec.js` drives `tests/support/taste.php`, which builds the fixture
out of the catalog rather than from fixed ids: it loves three films of one busy
genre, logs a viewing on each, writes the note with a token inside it, adds a
saved film, marks one more film seen without a heart, comments on the first film,
and picks the film the ranking ought to reach — a neighbour sharing at least two
genres with the seeds.

The last test then seeds five films of its own, because the catalog case cannot
be proved from the site's films: whether a film without a writeup lands in the
row depends on the member's neighbours that day. One of the five is loved; one
is its closest neighbour with no `abh_editorial` at all; two are twins with
identical fingerprints, one with a writeup and one without; and the fifth carries
a writeup flagged `abh_writeup_draft` with a planted token in it. The films are
deleted with the member.

The spec asserts that: the expected neighbour is in the row and nothing from the
library is; a viewing of a film nobody loved still carries weight, and more of it
the more obscure the film, with the two reserved seed seats going to films seen
and not loved; the owner sees the row while a visitor to the same profile does
not; the planted token appears nowhere in the page or the payload; a film with no
writeup is recommended and its page opens; the REST route answers the
nonce-authenticated owner while refusing an anonymous caller; and the picks modal
asks the server again instead of replaying a snapshot it saved with no tiles in
it. A snapshot still carrying the retired Next Up button or its menu is dropped
the same way, and on a page that draws no card at all the modal's bookmark still
names itself on hover, which is where the tips used to go missing. Two films with
the same score settle on the writeup rather than on the post
id. The draft film is recommended by its bare permalink with `writeup: false`,
and its page opens on the catalog version with the draft token nowhere in the
markup. The last tests drive the row's own buttons: the bookmark writes a journal
row on the Someday Stack with no queue flag and no viewing, and the film is not a
pick when the page is asked again; the **✕**, which sits first in the row's slots,
takes the tile off the row, leaves six tiles standing, writes no journal row, and
lands the film in the member's hidden meta so the row does not offer it again on
the way back in. The
test before them builds a film, renders its tile, trashes the film, renders the
tile again and clicks it: the live tile is a plain link, the dead one carries
`data-abh-mint`, and the click comes back at the same address with the film
published again — the mint is answered from a planted TMDB payload, so the
assertion is about the page returning and not about the network.

The last test covers the two promises the row makes beyond the catalog. Three
probe films are built to share one genre and a country with a seed (a neighbour,
so the gate accepts it) and one genre alone (refused — the shape of a 1991
Yugoslav comedy arriving under *Waitress*), and a second member is given twenty
films loved at exactly one weight, saved highest id first, so the order the
profile hands back can only be ascending if ties are broken by id rather than by
PHP 7's sort.

```
npx playwright test tests/taste.spec.js --project=chromium
```

