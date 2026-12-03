import { expect, test as setup } from '@playwright/test';
import { ACCOUNTS, session, signIn } from './roles';

for (const role of ACCOUNTS) {
  setup(`sign in as ${role}`, async ({ page }) => {
    await page.goto('/login');
    await signIn(page, `${role}@suki.test`);
    await expect(
      page
        .getByRole('navigation', { name: 'Main' })
        .or(page.getByRole('button', { name: 'Open navigation' }))
        .first(),
    ).toBeVisible();
    await page.context().storageState({ path: session(role) });
  });
}
