# Published writeups vs the TMDB prose stored on the same film

An audit record, not a design note. It exists because the number in it will back
a letter to TMDB, and because "the model never saw the synopsis" is a claim that
gets re-litigated.

Tool: **[../tests/support/writeup-borrowings.php](../tests/support/writeup-borrowings.php)**
(read-only; walks published movies, measures each live writeup against the
`cf_overview` and `cf_tagline` stored on that same film).

## What is measured

1. **The production matcher.** `abh_claude_overlap_runs` at window 8, the
   function the draft screen uses. Case and punctuation are ignored. Its
   arithmetic was checked against an independent longest-common-run of words:
   on every film it flagged, the reported length equalled the true shared
   length, with 0 over-reports and 0 under-reports.
2. **The detection floor.** Window 8 means a shared run of **8 identical
   consecutive words** is the smallest thing the matcher can see. Runs of 5-7
   words are invisible at that window and need window 5 (the audit runs both).
3. **A control.** Each writeup is also measured against the *next* film's prose,
   which it was never written from. Whatever that finds is the noise floor.

The synopsis and tagline have never been part of the drafting prompt (checked in
both the repo copy and the file deployed on live), so a match is the model's own
memory of the film or the writer's, not a copy of text handed to it.

## Result, live, 2026-10-14

| | |
|---|---|
| published movies | 454 |
| with a saved writeup | 313 |
| of those, flagged as unpublished draft | 72 |
| **live writeups audited** | **241** |
| writeup but no synopsis or tagline | 0 |

Longest run of identical consecutive words, live writeup vs its own film:

| band | films |
|---|---|
| 1-4 words | 217 |
| 5-7 words | 16 |
| 8-9 words | 3 |
| 10-11 words | 3 |
| 12-15 words | 1 |
| 16+ words | 1 |

At the production threshold of 12 words, **2** films are flagged. At 8 words,
**8**. The control found **0** runs at 8+ across 241 pairings, and 0 even in the
5-7 band: the short band is signal too, not accidental phrasing.

Two counts in this section differ by one and both are right: 16 films have their
*longest* run inside the 5-7 band, while 17 films *contain* a 5-7 run, because one
of them also carries a longer run. The local database (429 movies, 233 live
writeups) flags the same eight films as live, so the result is not an artefact of
either copy.

## The eight

| film | source | words | passage |
|---|---|---|---|
| Blood Beach | tagline | 18 | Just when you thought it was safe to go back in the water you can't get to it |
| Portrait of a Lady on Fire | synopsis | 13 | on an isolated island in Brittany at the end of the eighteenth century |
| Angel | tagline | 10 | High school honor student by day Hollywood hooker by night |
| Another Earth | synopsis | 10 | on the night a duplicate Earth is discovered in the |
| Marketa Lazarová | synopsis | 10 | he abducts Lazar's daughter Marketa on the eve of her |
| The Dark Backward | synopsis | 9 | comedian grows a third arm out of his back |
| Alps | synopsis | 9 | A nurse a paramedic a gymnast and her coach |
| Young Einstein | synopsis | 8 | the son of a Tasmanian apple farmer who |

Two of the eight are **taglines**, and both are famous quotable lines: the fix is
to paraphrase or drop the quotation, not to attribute it. The other six are
**bare plot facts** — a synopsis of the same plot has almost no other way to say
"comedian grows a third arm out of his back". None of the eight is critical
voice. Total affected text is about 88 words across 241 pieces.

## What this does not show

- **Only the two fields on the film are compared.** A writeup echoing some other
  description of the film — a Wikipedia plot, a disc label, another site's copy
  of the TMDB blurb — would not register here. The matcher can only check prose
  the site holds.
- **Paraphrase is invisible.** A sentence that keeps the model's information and
  structure but changes the words scores zero. So "no hit" is not "the model's
  memory left no trace"; it is "no run of eight words survived". This is the
  §1.C.v exposure, and human review is the only thing that addresses it.
- **Plot beats are not one of the two fields, deliberately.** `cf_plot` is a
  reduction of the synopsis and is now seeded automatically, so
  `abh_claude_draft_borrowings()` counts it as a drafting source only when an
  editor wrote or approved that set (`cf_plot_origin = editor`). A draft that
  echoes *seeded* beats is the model reusing its own reduction, not copied prose,
  and is not a finding on its own. The synopsis and the tagline, neither of which
  reaches the prompt, stay the signal — which is what this audit measures.
- **Draft-flagged writeups were excluded** (72 of them). They are not live.

## Deployment gap found while running this

The matcher is not on live. The deployed `claude-draft.php` is md5 `326ea976…`
dated 2026-10-06 and contains neither `abh_claude_overlap_runs` nor
`abh_claude_compare_words`; the repo copy is md5 `43614eb6…` and has both. The
live audit therefore ran a **verbatim transplant** of the two functions (diffed
against the repo source, identical modulo indentation) and says so on its face.
Until that file ships, nothing on live can run the check.

Checked separately, because the deployed prompt is what matters: live's older
file also does **not** put the overview or tagline in the model prompt.
`cf_overview` is collected into the film facts at lines 550 and 586, but no line
between there and the save handlers reads it, and there is no generic loop over
`$facts`, so the key is carried and never emitted.

## Recommendation: gate at 8, not 12

`abh_claude_draft_borrowings` defaults to `min_words = 12`, which flags 2 of the
8 detectable borrowings and lets 6 through. At 8 the gate catches all eight for a
review cost of 8 items out of 241 publishes (3.3%), and the control says a
5-word floor would still be clean. Lower the gate, and treat a tagline match as
"quote it or paraphrase it" rather than as a rewrite failure.

## Running it

Read-only, both places. Nothing is written to the database.

```sh
# live numbers (report also lands on the server at /tmp/abh-borrowings-live.txt)
ssh abh-live "ABH_AUDIT_REPORT=/tmp/abh-borrowings-live.txt \
  wp --path=\$HOME/public eval-file -" < tests/support/writeup-borrowings.php

# local numbers, the way the rest of the suite runs its PHP
docker exec devkinsta_fpm wp --allow-root \
  --path=/www/kinsta/public/anywherebuthollywood \
  eval-file /www/kinsta/public/anywherebuthollywood/tests/support/writeup-borrowings.php
```

Local runs on PHP 7.4 through the `wp` shim in `devkinsta_fpm`; live runs 8.5.
The human report lands in `test-results/abh-borrowings-audit.txt` unless
`ABH_AUDIT_REPORT` says otherwise, and the last line is an `ABH_JSON:` payload
for a spec to assert on.

