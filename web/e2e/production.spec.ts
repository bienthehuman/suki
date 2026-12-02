import { expect, test } from '@playwright/test';
import { ROLES, session } from './roles';

// Only against a deployed stack (E2E_BASE_URL): the built app behind Caddy, with its CSP.

for (const role of ROLES) {
  test.describe(role, () => {
    test.use({ storageState: session(role) });

    test('loads every screen without breaking the content security policy', async ({ page }) => {
      const problems: string[] = [];
      page.on('console', (m) => {
        if (m.type() === 'error') problems.push(m.text());
      });
      page.on('pageerror', (e) => problems.push(e.message));

      await page.goto('/');
      await expect(page.getByRole('navigation', { name: 'Main' }).getByRole('link').first()).toBeVisible();
      const links = await page.getByRole('navigation', { name: 'Main' }).getByRole('link').all();
      expect(links.length).toBeGreaterThan(0);
      const paths = await Promise.all(links.map((l) => l.getAttribute('href')));
      for (const path of paths) {
        await page.goto(path ?? '/'); // a full load, so the server's fallback to index.html is used
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
      }

      expect(problems).toEqual([]);
    });
  });
}

test('leaves the style guide out', async ({ page }) => {
  await page.goto('/style-guide');
  await expect(page.getByText("There's nothing here.")).toBeVisible();
});
