# Reconciling work from a second machine

> **Status:** This reconciliation finished on 19 October 2026. The deployed
> tree is tagged `live-2026-10-19`, and `live-snapshot-2026-10-18` has been
> retired. The commands below record the 18 October procedure; the snapshot ref
> they mention no longer exists.

Two machines deploy to the same site, and on 18 October one of them put a
finished feature on Live that no remote holds: the visitor-facing source list
under a writeup, 336 lines across `claude-draft.php`, `dark-mode.css` and
`movie-page.php`, in five commits on a branch called `public-writeup-sources`,
merged into that machine's local `main`. Nothing was lost. But for two days the
only copies were that machine and the server, and `git fetch` could not have
found it, because nothing had been pushed.

The cause was not the second machine, and not a forgotten commit: it was pushing
last. The work was committed, deployed, and still invisible to everyone else,
because "committed" and "shared" are two different states and only the first one
feels safe. Two machines only made the gap visible.

## What "reconciled" means

A commit whose custom code is byte-identical to what the server serves, so
`bin/check-live-drift.sh` prints `ok no drift` from any checkout. Not "it looks
the same" and not "their branch is merged": the hash matches, or the work is
still in two places.

## 1. Freeze the machine that has the work

Run this there and keep the output, because it is the only view of that checkout
anything else will get:

```sh
bin/report-machine-state.sh
```

Then read it in this order. **Branches with no copy on origin** first, **commits
no remote has** second, **uncommitted** third. The first two are already committed
and only unsafe from the disk's point of view; the third is the one that dies to
`git pull`, `git checkout .`, `git stash` and `git clean`, which are the commands
that empty working trees.

**If uncommitted files are listed**, commit them before anything else, to a branch
whose name says they are not finished:

```sh
git checkout -b <work>-wip   # carries the dirty edits with it
git add -u                   # tracked edits only; the checkout has WP core untracked
git commit -m "WIP: <what it is>"
```

**Then push every branch**, including that one, because pushing is the only step
that turns a local copy into one that survives the machine:

```sh
git push origin --all
```

If this machine's `main` has diverged -- "6 to pull, 16 unpushed" is that shape --
the push is **rejected for `main`**, because `main` is not a descendant of
`origin/main` and git will not overwrite it. Do not reach for `--force`: it would
delete the six commits this machine cannot see. Push the same commits under a
different remote name instead:

```sh
git push origin main:refs/heads/<machine>-main
```

Every commit is now on the server, under a name that cannot rewrite anything.

Do not merge, rebase or pull on that machine. It is the machine whose state is in
doubt, and its `main` is about to become an input to somebody else's merge; it
should not resolve anything, and it should not gain a merge commit that the other
machine would then duplicate.

## 2. Compare their commits with the server's before merging

Merging a tree that does not match Live creates a third divergent copy, so gate on
hashes, and read them out of the **commit**, not off the disk: uncommitted work on
that machine is not what is being reconciled, and the commit is what merges.

```sh
git fetch
for f in claude-draft.php dark-mode.css movie-page.php; do
	printf '%s  ' "$(git cat-file -p origin/public-writeup-sources:wp-content/mu-plugins/abh/$f | md5 -q)"
	echo "$f"
done
```

What the server is serving today:

| File | md5 |
|---|---|
| `claude-draft.php` | `872281cd0a8a4abb2e2cb67790a05801` |
| `dark-mode.css` | `2d76fce10d3ffc031ec9cda08764c397` |
| `movie-page.php` | `a0df81baa2bd2ab92cb1a67170e68835` |

**Match** -- their disk and the server agree; continue.
**Mismatch** -- they saved after deploying, or someone edited the server after
they saved. Settle that file by mtime (`ls -l` on both, remembering the server
runs UTC) and re-deploy or re-copy the winner before merging. Do not merge blind
and do not assume the newer machine holds the newer code.

## 3. Merge the branch, not the machine

```sh
git checkout seo-visibility
git merge --no-ff origin/public-writeup-sources
```

Merge the **feature branch**, never `<machine>-main`. A machine that has been
working for a week has other features on its main too, and every one of them
merged here becomes trunk without review — and makes step 4 impossible to pass,
because the merged tree then holds code the server is not running. `git log
--graph --oneline <machine>-main --not origin/main` says how many separate
features are waiting; each gets its own merge and its own deploy decision.

The branches should touch disjoint files -- this one writes `seo.php`, `bin/`,
`tests/` and `docs/`; that one writes the three source-list files -- so a clean
merge is the expected result. **A conflict is information**: it means the other
machine edited a file this branch also edited, and that file needs a decision
rather than a default.

### Which branches come across

A machine's `main` is a pile of features in the order they were built, and that
order is not a decision about what ships. Decide each branch before it lands:

| Branch | What it does | Decision, 19 October 2026 |
|---|---|---|
| `public-writeup-sources` | publishes the pages a fact check read, under the writeup | ship: the server already runs it |
| `comment-children-right-edge` | keeps a reply's right edge on the comments column's right edge | ship |
| `share-row-gap` | stands the share icons clear of the watchlist button on a phone | ship |
| `watch-provider-pills` | sets the watch providers as pills, named in full | not shipping |
| `disc-pills` | wears the watch-provider pill on every disc edition | not shipping |
| `disc-pill-icons` | moves the edition controls inside the pill, as a pencil and a cross | not shipping |

The three pill styles leave together: each is built on the one before it, so the
third means nothing without the second and the second without the first. There is
no partial pickup, and dropping one is not a reason to reopen the other two.

Nothing in that chain reached the server -- the drift check names three files and
none of them is a pill -- so "we no longer want it" costs nothing to honour. The
branches stay on the remote as the record of what was built and rejected, and the
film page keeps the rendering it has.

**The styling is part of the same record, so it goes on the same stack.** A look
is only reconsiderable if the markup it dresses sits under it: a styling branch
cut from `main` shows a pill with no pill beneath it, and a month later nobody can
tell what was being tried. Stack it on the tip of the chain (`7f8540e8`) so
`git log --oneline --graph` from the top reads markup, then dress, then revision.
The order is the argument. If those branches are ever deleted, tag the top of the
stack first; a tag survives a deleted branch and costs nothing.

The one thing not to do is let the same bytes live twice. If a loose commit mixes
pill dressing with film-page work, split it and send each half to its own
ancestry -- otherwise the next person applies both and wonders why nothing
changed. Anything that survives the split as film-page work ships on its own,
with its own deploy.

Two of the three that ship are **cherry-picks, not merges**. `share-row-gap` was
cut after the pills landed on that machine's main, so taking its merge commit
would drag the pills in with it; take `ea1a5276` itself. The comment fix predates
the pills and can come across either way, but take `78928d7e` for the same
reason: a patch, not a history. A conflict on either is the answer to a real
question -- whether that fix depended on pill markup -- and the patch gets
rewritten against the current page rather than the dependency returning.

The uncommitted styling on that machine gets the same question before it becomes
a branch: if `dark-mode.css` and `exports/additional-css.css` were being shaped to
dress the pills, they leave with them; if they are a pass of their own over the
film page, they ship on their own and get their own deploy.

## 4. Prove the result is what the server serves

```sh
git diff --stat origin/live-snapshot-2026-10-18 HEAD -- wp-content
```

Empty output means the merged tree is byte-for-byte the deployed one. Anything
printed means the server holds code no commit holds, and reconciling is not done.

```sh
ABH_SSH_PORT=<port> bin/check-live-drift.sh <user>@<host>
```

`ok no drift`, exit 0. This is the finish line, and it is checkable from any
machine -- the machine that wrote the code always reports no drift against its own
working tree, which is why it cannot be the one to judge.

Run it from a worktree when the checkout you are standing in is not the one you
merged:

```sh
git worktree add /tmp/verify HEAD && cd /tmp/verify && bin/check-live-drift.sh <user>@<host>
```

## 5. Test before it becomes the new truth

```sh
bin/sync-to-devkinsta.sh
```

DevKinsta syncs code from this repo, so any half it did not have is exercised for
the first time here. For the source list that means three cases the suite does not
yet assert: a film with a record and a published writeup renders the `<details>`;
a held writeup renders nothing; a record made before the check ranked its pages
still lists in provider order and its panel note does not claim an order the desk
cannot see.

## 6. Land it, mark it, retire the scaffolding

Merge `seo-visibility` into `main`, then tag the commit that matches the server:

```sh
git tag -a live-2026-10-18 -m "the code the server served on 18 October"
git push origin live-2026-10-18
```

That tag is what "main is what is deployed" actually needs, and a `production`
branch can point at those tags later without re-rooting anything.

With more than one feature arriving, tag the commit that step 4 proved, not the
tip of the branch afterwards. `live-2026-10-18` means "this tree is what the
server serves", so it cannot contain a feature still waiting for its own deploy;
land the rest after the tag, test them, deploy them, and tag again once the
server has them. One tag per deploy, each one checkable against a hash.

Then, and only then:

```sh
git push origin --delete live-snapshot-2026-10-18
git branch -D live-snapshot-2026-10-18
```

The snapshot is a rescue copy and has no value once a real commit holds the same
bytes. Delete it in the sitting that proves the commit, or it becomes a fourth
copy someone has to reason about.

## 7. Return the other machine to the trunk

Once the feature has landed and `origin/main` contains it:

```sh
git fetch
git rev-list --count origin/<machine>-main..main   # must be 0
git checkout main
git reset --hard origin/main
```

The count is a precondition, not a formality: `--hard` is safe only when every
commit that machine holds is already on the remote. Its work is then still
reachable through `<machine>-main`, and its `main` is the trunk again rather than
a fork of it.

Run `bin/report-machine-state.sh` there afterwards: clean tree, nothing unpushed,
`branches with no copy on origin: (none)`, and three files whose worktree, `HEAD`
and Live rows agree -- with the one exception that is allowed to disagree, a file
with newer uncommitted work, which the report now names as such.

## What this deliberately does not do

- **Pull the database down.** That is a content operation: it replaces the local
  site's posts and users with production's (no published posts, 778 tags) and
  resets the fixtures the suite builds. It does not reconcile code.
- **Make Live the trunk.** A main rooted on the server's file tree loses the
  history main points to, and it loses everything the repo tracks that the server
  never had: `bin/`, `tests/`, `docs/`, `playwright.config.js`, `package.json`,
  `.githooks`. It also does not make `main == Live`: the server additionally
  carries nine vendor plugins, a second and third theme, `uploads/` and the
  database. The tag in step 6 gives the same answer without any of that.
- **Track the vendor code.** `bloggers-magazinely` is a child theme whose parent
  `magazinely` is not in this repo, so the repo cannot render the site on its own.
  That is a real gap, and a separate decision from how two machines meet.
