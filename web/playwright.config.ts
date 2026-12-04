import { defineConfig, devices } from '@playwright/test';

/**
 * Two ways to run:
 * - Default: against the production build (`vite preview`, with the style guide built in),
 *   which proxies /api to API_PROXY. `make e2e` points it at e2e's own API (api-e2e in
 *   compose.yaml), on a database it rebuilds and seeds first, so the dev data stays as it was.
 * - E2E_BASE_URL set: against a deployed production stack (scripts/ci-production.sh),
 *   where the style guide is left out.
 */
const deployed = process.env.E2E_BASE_URL;

export default defineConfig({
  testDir: 'e2e',
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  // Two browsers at a time: with one per core, the axe checks and the e2e API starved each
  // other on a busy machine and tests timed out for no reason in the code.
  workers: 2,
  reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
  use: {
    baseURL: deployed ?? 'http://127.0.0.1:4173',
    ignoreHTTPSErrors: deployed !== undefined, // the CI stack serves a self-signed certificate
    trace: 'retain-on-failure',
  },
  projects: deployed
    ? [
        { name: 'setup', testMatch: /auth\.setup\.ts/ },
        {
          name: 'production',
          use: { ...devices['Desktop Chrome'] },
          dependencies: ['setup'],
          testIgnore: /style-guide/,
        },
      ]
    : [
        // Signs each demo role in once, through the sign-in page, and keeps the session.
        { name: 'setup', testMatch: /auth\.setup\.ts/ },
        { name: 'desktop', use: { ...devices['Desktop Chrome'] }, dependencies: ['setup'], testIgnore: /production/ },
        { name: 'phone', use: { ...devices['Pixel 7'] }, dependencies: ['setup'], testIgnore: /production/ },
      ],
  ...(deployed
    ? {}
    : {
        webServer: {
          command: 'pnpm build && pnpm preview',
          url: 'http://127.0.0.1:4173',
          env: { VITE_STYLE_GUIDE: 'true' },
          reuseExistingServer: !process.env.CI,
          timeout: 120_000,
        },
      }),
});
