const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

// The DevKinsta site holds its own copy of this repo's code: only
// ~/DevKinsta/public is mounted into the containers, so the repo cannot be
// symlinked in and an edit here does not reach the browser on its own. Two
// readers see the site's copy -- WordPress loading mu-plugins, and
// `wp eval-file .../tests/support/*.php`, which is how every PHP helper runs --
// so a site that has drifted silently tests the code it has instead of the code
// in git, and reports it green. Each run therefore looks before it drives: if
// the site is stale, it is copied from the repo first.
const REPO = path.resolve(__dirname, '..', '..');
const SYNC = path.join(REPO, 'bin', 'sync-to-devkinsta.sh');

// The default base URL is the DevKinsta site. A run pointed anywhere else (a
// staging host, say) has no business writing into the local site folder.
function runsAgainstLocalSite() {
  const base = process.env.PLAYWRIGHT_BASE_URL;
  if (!base) {
    return true;
  }
  try {
    return /\.local$/i.test(new URL(base).hostname);
  } catch (error) {
    return false;
  }
}

const WP_PATH = '/www/kinsta/public/anywherebuthollywood';

function wpCli(args) {
  return execFileSync(
    'docker',
    ['exec', 'devkinsta_fpm', 'wp', '--allow-root', `--path=${WP_PATH}`, ...args],
    { encoding: 'utf8' }
  ).trim();
}

// WordPress core updates itself outside this repo. When the files move ahead of
// the database, every wp-admin request lands on upgrade.php ("Database Update
// Required") and the administrator specs fail before the screen they asked for.
// Bring the local schema up to the installed core before the browser starts.
function upgradeLocalDatabase() {
  let installed;
  let required;
  try {
    installed = wpCli(['option', 'get', 'db_version']);
    required = execFileSync(
      'docker',
      [
        'exec',
        'devkinsta_fpm',
        'php',
        '-r',
        `require "${WP_PATH}/wp-includes/version.php"; echo $wp_db_version;`,
      ],
      { encoding: 'utf8' }
    ).trim();
  } catch (error) {
    return;
  }
  if (!installed || !required || installed === required) {
    return;
  }
  execFileSync(
    'docker',
    ['exec', 'devkinsta_fpm', 'wp', '--allow-root', `--path=${WP_PATH}`, 'core', 'update-db'],
    { stdio: 'inherit' }
  );
  console.log(`devkinsta: updated the WordPress database from ${installed} to ${required}`);
}

module.exports = async function globalSetup() {
  if (!runsAgainstLocalSite()) {
    return;
  }
  upgradeLocalDatabase();
  if (process.env.ABH_SKIP_DEVKINSTA_SYNC === '1') {
    return;
  }
  if (!fs.existsSync(SYNC)) {
    return;
  }
  try {
    // --check copies nothing; exit status 1 is the script saying the site is
    // stale. Anything else is a site that is not there, which is not this
    // run's problem to report -- the suite will fail on its own soon enough.
    execFileSync(SYNC, ['--check'], { stdio: 'ignore' });
    return;
  } catch (error) {
    if (error.status !== 1) {
      return;
    }
  }
  execFileSync(SYNC, [], { stdio: 'inherit' });
  console.log('devkinsta: the site folder was stale, so it was copied from the repo first');
};
