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

module.exports = async function globalSetup() {
  if (process.env.ABH_ALLOW_CONCURRENT_RUN === '1') {
    return;
  }
  const held = readLock();
  if (held && held.pid !== process.pid && runIsAlive(held.pid)) {
    throw new Error(
      `Another ABH Playwright run is active (pid ${held.pid}, started ${held.started}). ` +
        'This suite shares one WordPress site and one Mailhog inbox, so two runs race on abhplay* ' +
        'users, wp-admin sessions, and confirmation email. Wait for it to finish, or set ' +
        'ABH_ALLOW_CONCURRENT_RUN=1 to override.'
    );
  }
  fs.writeFileSync(LOCK, JSON.stringify({ pid: process.pid, started: new Date().toISOString() }));
  process.on('exit', () => {
    const current = readLock();
    if (current && current.pid === process.pid) {
      try {
        fs.unlinkSync(LOCK);
      } catch (error) {
        // Already removed.
      }
    }
  });
};
