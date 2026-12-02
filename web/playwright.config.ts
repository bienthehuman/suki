import { defineConfig, devices } from '@playwright/test';

// Runs against the production build (`vite preview`), with the style guide built in.
// The preview proxies /api to the dev stack's API, which must be up and seeded.
export default defineConfig({
  testDir: 'e2e',
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
  use: { baseURL: 'http://127.0.0.1:4173', trace: 'retain-on-failure' },
  projects: [
    // Signs each demo role in once, through the sign-in page, and keeps the session.
    { name: 'setup', testMatch: /auth\.setup\.ts/ },
    { name: 'desktop', use: { ...devices['Desktop Chrome'] }, dependencies: ['setup'] },
    { name: 'phone', use: { ...devices['Pixel 7'] }, dependencies: ['setup'] },
  ],
  webServer: {
    command: 'pnpm build && pnpm preview',
    url: 'http://127.0.0.1:4173',
    env: { VITE_STYLE_GUIDE: 'true' },
    reuseExistingServer: !process.env.CI,
    timeout: 120_000,
  },
});
