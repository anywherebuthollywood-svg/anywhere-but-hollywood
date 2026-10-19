# Reconciling work from a second machine

Two machines deploy to the same site, and on 18 October one of them put a
finished feature on Live that no commit anywhere holds: the visitor-facing source
list under a writeup, 336 lines across `claude-draft.php`, `dark-mode.css` and
`movie-page.php`. Nothing was lost, but for two days the only complete copies were
the server and one working tree, and `git fetch` could not have found it.

The cause was not the second machine. It was deploying before committing: the
change existed only in an editor buffer's history when it went out over `ssh`.
Two machines only made it invisible.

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

Then commit before touching anything else. `git pull`, `git checkout .`,
`git stash` and `git clean` are how the work dies -- it exists in one working tree
at this point, and those commands are the ones that empty working trees.

```sh
git checkout -b published-writeup-sources   # carries the dirty edits with it
git add -u                                  # tracked edits only
git add <untracked files the report showed that belong there>
git commit -m "Publish the pages a fact check read, under the writeup"
git push -u origin published-writeup-sources
```

Push only. Do not merge, rebase or pull on that machine: it is the machine whose
state is in doubt, so it should not be the one resolving anything.

If the report also shows commits on other branches that no remote has, push those
branches too -- one push per branch, no consolidation.

## 2. Compare their bytes with the server's before merging

Merging a tree that does not match Live creates a third divergent copy, so gate on
hashes:

```sh
git fetch
for f in claude-draft.php dark-mode.css movie-page.php; do
	printf '%s  ' "$(git cat-file -p origin/published-writeup-sources:wp-content/mu-plugins/abh/$f | md5 -q)"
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

## 3. Merge into one branch

```sh
git checkout seo-visibility
git merge --no-ff origin/published-writeup-sources
```

The branches should touch disjoint files -- this one writes `seo.php`, `bin/`,
`tests/` and `docs/`; that one writes the three source-list files -- so a clean
merge is the expected result. **A conflict is information**: it means the other
machine edited a file this branch also edited, and that file needs a decision
rather than a default.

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
branch can point at those tags later without re-rooting anything. Then, and only
then:

```sh
git push origin --delete live-snapshot-2026-10-18
git branch -D live-snapshot-2026-10-18
```

The snapshot is a rescue copy and has no value once a real commit holds the same
bytes. Delete it in the sitting that proves the commit, or it becomes a fourth
copy someone has to reason about.

## 7. Repeat on the other machine

`git pull`, then `bin/report-machine-state.sh` should show a clean tree, nothing
unpushed, and `matches the snapshot of Live` -- or, once the snapshot is deleted,
the same hashes as the commit. `check-live-drift.sh` should be green there too.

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
