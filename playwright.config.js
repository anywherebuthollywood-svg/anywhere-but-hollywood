const { defineConfig, devices } = require('@playwright/test');
const { abhTheme, abhThemeStorageState } = require('./tests/support/theme');

const dark = abhTheme() === 'dark';
const use = {
  baseURL: process.env.PLAYWRIGHT_BASE_URL || 'https://anywherebuthollywood.local',
  ignoreHTTPSErrors: true,
  extraHTTPHeaders: {
    'X-ABH-Playwright': '1',
  },
  colorScheme: dark ? 'dark' : 'light',
  storageState: abhThemeStorageState(),
};

module.exports = defineConfig({
  testDir: './tests',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  globalSetup: [
    // The lock comes first: syncing the site while another run is driving it
    // would swap the code under that run mid-test.
    require.resolve('./tests/support/run-lock'),
    require.resolve('./tests/support/devkinsta-fresh'),
  ],
  use,
  projects: [
    {
      name: 'chromium',
      use: { browserName: 'chromium' },
    },
    {
      name: 'mobile',
      dependencies: ['chromium'],
      use: {
        ...devices['iPhone 13'],
        browserName: 'chromium',
      },
    },
  ],
});
