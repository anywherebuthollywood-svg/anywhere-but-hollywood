const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

// Every spec drives the same WordPress site, the same Mailhog inbox, and the
// same abhplay* users, so a second concurrent run corrupts the first: a
// wp('forget-register') in one run deletes the abhplayreg user the other run is
// mid-registration with (the signup is then rejected as a duplicate email and
// the confirmation mail never arrives), and two sessions for the same wp-admin
// user invalidate each other. Fail fast with a real message instead of letting
// it surface later as a "No confirmation link" or wp-admin timeout.
const LOCK = path.join(os.tmpdir(), 'abh-playwright-run.lock');

// A killed run cannot remove its own lock, and the VS Code Playwright test
// server hosts runs from one long-lived process: a live pid is not proof that
// a run is still going. The lock carries a heartbeat instead, so a run that
// stops updating it is treated as stale even while its pid answers signals.
const HEARTBEAT_MS = 15 * 1000;
const STALE_MS = 2 * 60 * 1000;

function runIsAlive(pid) {
  if (!Number.isInteger(pid) || pid <= 0) {
    return false;
  }
  let signalled = true;
  try {
    process.kill(pid, 0);
  } catch (error) {
    // ESRCH means the pid is gone; EPERM means it exists but is not ours, so it
    // still needs the command-line check below (pid 1 is never our run).
    signalled = error.code === 'EPERM';
  }
  if (!signalled) {
    return false;
  }
  try {
    return /playwright/i.test(execFileSync('ps', ['-o', 'command=', '-p', String(pid)], { encoding: 'utf8' }));
  } catch (error) {
    return false; // ps reports no such process, so the lock is stale.
  }
}

function readLock() {
  try {
    return JSON.parse(fs.readFileSync(LOCK, 'utf8'));
  } catch (error) {
    return null;
  }
}

function writeLock(data) {
  fs.writeFileSync(LOCK, JSON.stringify(data));
}

function lockIsFresh(held) {
  const beat = Date.parse((held && (held.heartbeat || held.started)) || '');
  return Number.isFinite(beat) && Date.now() - beat < STALE_MS;
}

function releaseLock(token) {
  const current = readLock();
  if (current && current.token === token) {
    try {
      fs.unlinkSync(LOCK);
    } catch (error) {
      // Already removed.
    }
  }
}

module.exports = async function globalSetup() {
  if (process.env.ABH_ALLOW_CONCURRENT_RUN === '1') {
    return;
  }
  const held = readLock();
  if (held && held.pid !== process.pid && runIsAlive(held.pid) && lockIsFresh(held)) {
    throw new Error(
      `Another ABH Playwright run is active (pid ${held.pid}, started ${held.started}). ` +
        'This suite shares one WordPress site and one Mailhog inbox, so two runs race on abhplay* ' +
        'users, wp-admin sessions, and confirmation email. Wait for it to finish, or set ' +
        'ABH_ALLOW_CONCURRENT_RUN=1 to override.'
    );
  }
  const token = `${process.pid}-${Date.now()}`;
  const started = new Date().toISOString();
  writeLock({ pid: process.pid, token, started, heartbeat: started });
  const beat = setInterval(() => {
    const current = readLock();
    if (!current || current.token !== token) {
      return;
    }
    writeLock({ ...current, heartbeat: new Date().toISOString() });
  }, HEARTBEAT_MS);
  beat.unref();
  process.on('exit', () => {
    clearInterval(beat);
    releaseLock(token);
  });
  // Playwright awaits this after the last test, even when it has just
  // force-killed a stuck worker. Without it, a run hosted by the test server
  // leaves the lock behind for as long as that server stays alive.
  return async function globalTeardown() {
    clearInterval(beat);
    releaseLock(token);
  };
};
