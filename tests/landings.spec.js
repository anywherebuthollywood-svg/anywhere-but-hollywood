const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');

function wp(action, file = 'landings.php') {
  const output = execFileSync(
    'docker',
    [
      'exec',
      '-e',
      `ABH_TEST_ACTION=${action}`,
      'devkinsta_fpm',
      'wp',
      '--allow-root',
      '--path=/www/kinsta/public/anywherebuthollywood',
      'eval-file',
      `/www/kinsta/public/anywherebuthollywood/tests/support/${file}`,
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

test.describe('landings counter', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(90_000);

  test.beforeAll(() => {
    // The gate needs a real administrator to sign in as, and the member account
    // is made by the gate action itself.
    wp('ensure', 'admin.php');
    wp('cleanup');
  });

  test.afterAll(() => {
    wp('cleanup');
  });

  test('the dashboard landing on a movie page is not a landing', () => {
    const gate = wp('gate');
    expect(gate.error).toBeUndefined();

    // The environment gate first: a local host, in a test run, writes nothing.
    expect(gate.local_run).toBe(false);
    expect(gate.reader_counted).toBe(false);

    // The rule underneath, asked as if the request had arrived on the live site.
    expect(gate.reader).toBe(true);
    expect(gate.admin_id).toBeGreaterThan(0);
    expect(gate.admin_view).toBe(true);
    expect(gate.admin).toBe(false);
    expect(gate.admin_should_count).toBe(false);

    // Members are the audience: signed in, no dashboard, still readers.
    expect(gate.member_id).toBeGreaterThan(0);
    expect(gate.member_is_admin).toBe(false);
    expect(gate.member).toBe(true);

    // Previews, bots and the excluded addresses from Settings → Analytics.
    expect(gate.preview).toBe(false);
    expect(gate.bot).toBe(false);
    expect(gate.ignored_ip).toBe(false);
  });

  test('a total and a unique count are read from the same landings', () => {
    const seed = wp('seed');
    expect(seed.error).toBeUndefined();

    // Three landings by two people: a repeat on the day, and a second day.
    expect(seed.first.total).toBe(3);
    expect(seed.first.unique).toBe(2);
    expect(seed.first.channels).toEqual({ facebook: 3 });
    expect(seed.first.days).toBeGreaterThan(0);

    // One row per movie, day, channel and placement; one row per movie, day
    // and visitor. The repeat and the second beacon on the same key add neither.
    expect(seed.rows).toBe(3);
    expect(seed.visitor_rows).toBe(3);

    // A beacon with no usable visitor id still lands, and counts no person.
    expect(seed.second.total).toBe(2);
    expect(seed.second.unique).toBe(1);

    expect(seed.since).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    expect(seed.sanitize_bad).toBe('');
    expect(seed.sanitize_short).toBe('');
    expect(seed.sanitize_upper).toHaveLength(32);
  });

  test('the beacon sends a visitor id, and says when the page is a preview', async ({ page }) => {
    const catalog = wp('catalog-url', 'admin.php');
    test.skip(!catalog.url, 'no published movie page is available');

    let beacon = null;
    page.on('request', (request) => {
      if (!request.url().includes('admin-ajax.php')) {
        return;
      }
      const body = request.postData() || '';
      if (body.includes('action=abh_landing')) {
        beacon = new URLSearchParams(body);
      }
    });

    const first = await page.goto(catalog.url);
    expect(first.status()).toBe(200);
    await expect.poll(() => (beacon ? beacon.get('vid') : '')).toMatch(/^[a-f0-9]{32}$/);
    expect(beacon.get('movie')).toBe(String(catalog.id));
    expect(beacon.get('prev')).toBe('');

    // A preview copy of the page says so, and the browser keeps the same id:
    // one reader looking twice is one person, not two.
    const visitor = beacon.get('vid');
    beacon = null;
    await page.evaluate(() => {
      try {
        sessionStorage.clear();
      } catch (err) {
        // Nothing to clear.
      }
    });
    const preview = await page.goto(`${catalog.url}?preview=true`);
    expect(preview.status()).toBe(200);
    await expect.poll(() => (beacon ? beacon.get('prev') : '')).toBe('1');
    expect(beacon.get('vid')).toBe(visitor);
  });

  test('the seed and the member account are removed again', () => {
    const done = wp('cleanup');
    expect(done.rows).toBe(3);
    expect(done.visitors).toBe(3);
    expect(done.member).toBe(1);

    // Nothing left to remove, and nothing left in either table.
    const again = wp('cleanup');
    expect(again.rows).toBe(0);
    expect(again.visitors).toBe(0);
    expect(again.member).toBe(0);
  });
});
