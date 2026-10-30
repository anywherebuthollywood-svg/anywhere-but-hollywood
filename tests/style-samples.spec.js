const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');

function wp(action, file = 'style-samples.php') {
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

const LEADERS = [
  'ABH Voice Sample Bravo',
  'ABH Voice Sample Alpha',
  'ABH Voice Sample Charlie',
  'ABH Voice Sample Delta',
  'ABH Voice Sample Echo',
];

test.describe('voice samples sent with a draft', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(120_000);

  let seeded;

  test.beforeAll(() => {
    const seed = wp('seed');
    expect(seed.error).toBeUndefined();
    seeded = seed.films;
    expect(Object.keys(seeded)).toHaveLength(7);
  });

  test.afterAll(() => {
    wp('cleanup');
  });

  test('the five are the writeups that brought the most hits to the site', () => {
    const order = wp('rank').order;

    expect(order.map((row) => row.title)).toEqual(LEADERS);
    expect(order.map((row) => row.hits)).toEqual([90006, 90006, 90004, 90003, 90002]);
    // Every one of them is a fixture: nothing the site already holds outranks
    // them, and nothing with fewer hits displaced one.
    expect(order.map((row) => row.name)).toEqual(['Bravo', 'Alpha', 'Charlie', 'Delta', 'Echo']);
  });

  test('a tie in hits is broken by engagement, not by query order', () => {
    const order = wp('rank').order;
    const alpha = order.find((row) => row.name === 'Alpha');
    const bravo = order.find((row) => row.name === 'Bravo');

    // Same landings, and Bravo carries forty reactions to Alpha's one.
    expect(alpha.hits).toBe(bravo.hits);
    expect(bravo.score).toBeGreaterThan(alpha.score);
    expect(order.indexOf(bravo)).toBeLessThan(order.indexOf(alpha));
  });

  test('the writeup with the most engagement and no landings is not sent', () => {
    const order = wp('rank').order;
    const titles = order.map((row) => row.title);

    // Golf reads 500,000 engagements and no landings: the ranking is the hits,
    // so it sits behind every writeup that brought a reader.
    expect(titles).not.toContain('ABH Voice Sample Golf');
    expect(order.every((row) => row.hits > 0)).toBe(true);
  });

  test('landings from an outlet that is not Facebook do not rank a writeup', () => {
    const channels = wp('channels');

    // Foxtrot's readers are real and numerous; they did not arrive from the
    // post, so the ranking does not count them.
    expect(channels.foxtrot_total).toBe(120000);
    expect(channels.facebook_hits.Foxtrot).toBe(0);
    expect(channels.facebook_hits.Alpha).toBe(90006);
    expect(wp('rank').order.map((row) => row.title)).not.toContain('ABH Voice Sample Foxtrot');
  });

  test('the film being drafted is left out and the next one moves up', () => {
    const excluded = wp('exclude');

    // Alpha leads the ranking, so leaving it out hands the first slot to Bravo.
    expect(excluded.order).toHaveLength(5);
    expect(excluded.order[0].title).toBe('ABH Voice Sample Bravo');
    expect(excluded.order.map((row) => row.title)).not.toContain('ABH Voice Sample Alpha');
    expect(excluded.order.map((row) => row.id)).not.toContain(excluded.excluded);
  });

  test('two requests for the same film are sent the same five', () => {
    expect(wp('rank').order).toEqual(wp('rank').order);
  });
});
