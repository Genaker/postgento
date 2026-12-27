import { defineConfig } from '@playwright/test';

// The shop to test. Without SHOP_URL, PHP serves the shop of this repository, which has to have this base URL.
const url = process.env.SHOP_URL || 'http://127.0.0.1:8082/';

export default defineConfig({
  testDir: 'tests',
  timeout: 60_000,
  expect: { timeout: 20_000 },
  forbidOnly: !!process.env.CI,
  workers: 2,
  reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
  use: {
    baseURL: url,
    channel: 'chrome',
    actionTimeout: 20_000,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [
    { name: 'storefront', testDir: 'tests/storefront' },
    { name: 'login', testDir: 'tests/admin', testMatch: 'login.setup.js' },
    {
      name: 'admin',
      testDir: 'tests/admin',
      dependencies: ['login'],
      timeout: 120_000,
      use: { storageState: '.auth/admin.json', viewport: { width: 1440, height: 900 } },
    },
    {
      // They change what the whole shop shows
      name: 'whole shop',
      testDir: 'tests/whole',
      dependencies: ['storefront', 'admin'],
      timeout: 240_000,
      use: { storageState: '.auth/admin.json', viewport: { width: 1440, height: 900 } },
    },
  ],
  webServer: process.env.SHOP_URL ? undefined : {
    command: 'php -S 127.0.0.1:8082 -t pub phpserver/router.php',
    cwd: '../../..',
    url,
    timeout: 120_000,
    stderr: 'ignore',
    env: { PHP_CLI_SERVER_WORKERS: '6' },
  },
});
