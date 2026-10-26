# Taste

What a member's own history says they will like next.

## The framing

The site already knows two things it never puts together.

It knows what a member did: `abh_library` holds a rating, a watch state, the
viewings logged against a film and the notes kept beside it, and the comments
table holds what they said in public. It also knows what *similar* means — the
fingerprint score behind "More Like This" compares genres, directors, writers,
cinematography, music, cast, studios, collection, country and decade, and
weights each shared term by how rare it is in the catalog.

Taste is not a new model. It is that existing score, applied to a member instead
of to one film: score the catalog against the films they liked, subtract the
films they did not, and show what comes top with the reason attached.

## What already exists

| Piece | Where |
|---|---|
| Ratings, watch state, viewings, notes | `abh_library`, `abh_library_viewings` (library-store.php) |
| Public comments on films | `wp_comments`, plus the site's own approval and sorting layers |
| Film fingerprint and similarity score | `abh_movie_related_fingerprint()`, `abh_movie_related_df()`, `abh_movie_related_fingerprint_score()` (fb-visit.php) |
| The catalog / writeup distinction | `abh_movie_is_catalog()`, `abh_movie_has_writeup()`, `abh_writeup_is_draft()`, `abh_writeup_is_held()` (editorial.php) |
| Ranker, payload, row, route | `taste.php` |

## The signals

Weights live in `abh_taste_weights()` so they are read in one place.

| Signal | Weight | Why this weight |
|---|---|---|
| Rating 5 | +1.50 | The one explicit statement of taste. |
| Rating 4 | +1.00 | Liked, without the enthusiasm. |
| Rating 3 | +0.35 | Mixed; it should steer, not lead. |
| Rating 2 | −0.55 | Disliked. Counted as a *negative* seed. |
| Rating 1 | −0.90 | A film to push its neighbours away from. |
| Watchlist row, unrated | +0.50 | A stated intention — the strongest behavioural signal. |
| Logged, unrated | +0.30 | Watched, but never said what they thought. |
| Each viewing beyond the first | +0.12, cap +0.36 | A rewatch is a return visit. |
| Each public comment on the film | +0.25, cap +0.50 | Engagement in public. |
| A private note on the film | up to +0.60 | Writing about a film is engagement; the *weight* is all the score reads. |

A note and a comment can only add to a positive weight. Writing about a film you
rated one star does not make you like it, so dislike stays dislike.

## The privacy rule

The private note is the one piece of member data on this site that was never
meant to be read by anyone else. It is allowed to do two things:

1. **Move its own film's weight.** A film with a note counts for more than the
   same film without one.
2. **Raise a term the member names in writing**, but only if that term is one
   the catalog already uses — a genre, a country — and only for films they
   liked. A note about "a rainy Sunday giallo" raises horror or thriller only if
   a film they liked carries those genres. Words the catalog has never heard of
   are ignored rather than guessed at.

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
- Reasons name public facts only: the film they rated, the film they watched,
  the genre their liked films share. No note is quoted, paraphrased or
  summarised, and the note's length is never shown.

The rule the tests enforce is blunt: a token planted in the note during seeding
must appear nowhere in the page HTML or the REST body.

## How the ranking works

1. **Seeds.** The member's six strongest positive films. Dislikes are kept
   separately and are never seeds.
2. **The pool.** Every published film not already in the member's library — with
   or without a writeup. A catalog film has a page (the disc shelf, the search
   entry, the film behind a library row), so it is a page worth opening; the only
   gate left is that the page has a *face*: a poster the card can show, or a
   writeup to read. A film whose writeup is still a draft or held for a date is in
   the pool too, because the film page is public either way and only the writeup
   is waiting — and what is recommended is the page, never the prose: the url is
   the bare permalink and `writeup` is `false`, so nothing in the row points at
   a writeup a reader cannot open. Draft prose reaches a browser only under
   `?abh_preview=1`, and only for someone who can compose (`abh_movie_previewing()`).
3. **The score.** Each candidate is scored against each seed with the existing
   fingerprint score, multiplied by the seed's weight. Candidates with nothing in
   common with any seed are dropped before scoring, which keeps the idf pass off
   the whole catalog.
4. **The subtraction.** The three strongest disliked films are scored the same
   way and subtracted at 0.55 of their weight, so a disliked director pushes his
   other films down instead of only failing to push anything up.
5. **The nudge.** A small bonus (0.60 per point, capped at 4) for genres and
   countries the member's history — and their writing — keeps returning to.
6. **The reason.** The seed that contributed most, named with the fact that
   earned it ("Because you rated The Cremator (1969) 5 stars"), plus one theme
   line ("Drama is a genre you return to").

A writeup earns a film nothing in the score. It settles a dead heat: two films
with the same fingerprint and the same seed weight put the one with a writeup to
read first. Of the 473 films in the catalog, 249 carry a writeup a reader can
open today, 74 have one still in the draft pile or held for a date, and 150 have
none at all — and the row mixes all three, which is the point. A member who rates
a disc-only film 5 stars should see its neighbours, not only its
better-documented ones.

The result is cached in a transient keyed by member and validated against a hash
of every library row, its viewing count, every comment, and a stamp of the
published catalog (film count and latest `post_modified_gmt`). A rating, a
second viewing, or a newly published film invalidates the row without any save
hook having to remember to do it. A change that touches only post meta, such as
a writeup leaving draft, waits for the twelve-hour transient.

The profile lede counts library films once. A film that is both rated and watched
is one film, not two.

## Surfaces

| Surface | Where | Who |
|---|---|---|
| "Picked for you" row | `abh_profile_render()` on the owner's profile | the member |
| `[abh_taste limit="6"]` | any page or post | the member |
| `GET /wp-json/abh/v1/taste?limit=&fresh=1` | REST, `abh/v1` | the member, nonce-authenticated |

A cookie-authenticated REST call needs the `wp_rest` nonce; the row publishes it
in `data-rest-nonce` for exactly that reason. Without it WordPress treats the
call as anonymous and the route answers 401 even for the signed-in owner.

Because the row is owner-only it must never sit behind a page cache shared with
other visitors. Logged-in profiles are not page-cached, which is what makes the
row safe today; caching the profile page for members would turn this from a
privacy-preserving list into a leak.

## What it does not do

- **No cold start.** A member with no library gets an empty row, not a bestseller
  list. A recommendation that is not about them is not a recommendation; if a
  starter row is wanted, it should be built and labelled as something else.
- **No collaborative filtering.** "People who liked this also liked" is a
  different product with a different privacy question — it needs other members'
  behaviour, and the site has no consent story for that. Taste reads only the
  member's own history.
- **No TMDB calls.** Everything comes from meta already stored on the film.
- **No learning from clicks.** Opening a recommendation does not feed back into
  the ranking yet; that needs a decision about retention first.
- **No site-wide pool cache.** The pool is fingerprinted per cold read. With 470
  candidates that is ~110ms; a shared cache keyed by the pool's own signature is
  the obvious next step if the catalog grows an order of magnitude.
- **No tuning UI.** The weights are constants in code, on purpose: a knob nobody
  has calibrated is worse than a weight someone can read and change in review.

## Testing

`tests/taste.spec.js` drives `tests/support/taste.php`, which builds the fixture
out of the catalog rather than from fixed ids: it rates three films of one busy
genre (5/5/4), logs a viewing on each, writes the note with a token inside it,
adds a watchlist row, rates one film one star, comments on the first film, and
picks the film the ranking ought to reach — a neighbour sharing at least two
genres with the seeds.

The last test then seeds five films of its own, because the catalog case cannot
be proved from the site's films: whether a film without a writeup lands in the
row depends on the member's neighbours that day. One of the five is rated; one
is its closest neighbour with no `abh_editorial` at all; two are twins with
identical fingerprints, one with a writeup and one without; and the fifth carries
a writeup flagged `abh_writeup_draft` with a planted token in it. The films are
deleted with the member.

The spec asserts five things: the expected neighbour is in the row and nothing
from the library is; the owner sees the row while a visitor to the same profile
does not; the planted token appears nowhere in the page or the payload; a film
with no writeup is recommended and its page opens; and the REST route answers
the nonce-authenticated owner while refusing an anonymous caller. Two films with
the same score settle on the writeup rather than on the post id. The draft film
is recommended by its bare permalink with `writeup: false`, and its page opens
on the catalog version with the draft token nowhere in the markup.

```
npx playwright test tests/taste.spec.js --project=chromium
```

