import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { session } from './roles';

// An admin managing accounts, on desktop. Each test makes its own accounts and changes
// nothing seeded, so the other specs' sign-ins are untouched.
test.use({ storageState: session('admin') });
test.beforeEach(({ isMobile }) => test.skip(isMobile, 'admin work is a desktop task'));

const WCAG = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

async function axe(page: Page) {
  const out: string[] = [];
  for (const scheme of ['light', 'dark'] as const) {
    await page.emulateMedia({ colorScheme: scheme, reducedMotion: 'reduce' });
    const { violations } = await new AxeBuilder({ page }).withTags(WCAG).analyze();
    out.push(...violations.map((v) => `${scheme} ${v.id}`));
  }
  return out;
}

/** A select's button is named by its value, then its label: "South warehouse Works in". */
async function select(page: Page, scope: ReturnType<Page['getByRole']>, label: string, option: string) {
  await scope.getByRole('button', { name: new RegExp(` ${label}$`) }).click();
  await page.getByRole('option', { name: option, exact: true }).click();
}

test('lists accounts by role and search, and passes axe', async ({ page }) => {
  await page.goto('/users');
  const users = page.getByRole('grid', { name: 'Users' });
  await expect(users.getByText('warehouse@suki.test')).toBeVisible();
  await expect(users.getByText('customer@suki.test')).toBeVisible();

  await select(page, page.getByRole('main'), 'Role', 'Warehouse');
  await expect(page).toHaveURL(/role=warehouse/);
  await expect(users.getByText('warehouse@suki.test')).toBeVisible();
  await expect(users.getByText('customer@suki.test')).toBeHidden();

  await page.getByRole('searchbox', { name: 'Search' }).fill('no such person');
  await expect(page.getByText('No users match.').filter({ visible: true })).toBeVisible();
  await page.getByRole('searchbox', { name: 'Search' }).fill('');
  await expect(users.getByText('warehouse@suki.test')).toBeVisible();
  expect(await axe(page)).toEqual([]);
});

test('adds warehouse staff, refusing what the role needs, then deactivates them', async ({ page }) => {
  const email = `pia-${Date.now()}@example.com`;
  await page.goto('/users');
  await page.getByRole('button', { name: 'Add user' }).click();
  const dialog = page.getByRole('dialog', { name: 'Add a user' });
  await dialog.getByLabel('Name').fill('Pia Picker');
  await dialog.getByLabel('Email').fill(email);
  await select(page, dialog, 'Role', 'Warehouse');
  await dialog.getByLabel('Password', { exact: true }).fill('short');
  await dialog.getByRole('button', { name: 'Add user' }).click();
  await expect(dialog.getByText('Choose the warehouse they work in.')).toBeVisible();
  await expect(dialog.getByText('At least 12 characters.', { exact: true })).toBeVisible();
  expect(await axe(page)).toEqual([]);

  await select(page, dialog, 'Works in', 'South warehouse');
  await dialog.getByLabel('Password', { exact: true }).fill('correct horse battery');
  await dialog.getByRole('button', { name: 'Add user' }).click();
  await expect(dialog).toBeHidden();

  await page.getByRole('searchbox', { name: 'Search' }).fill(email);
  await expect(page.getByRole('grid', { name: 'Users' }).getByRole('row')).toHaveCount(2); // the header and theirs
  const row = page.getByRole('grid', { name: 'Users' }).getByRole('row').filter({ hasText: email });
  await expect(row.getByText('South warehouse')).toBeVisible();
  await expect(row.getByText('Never')).toBeVisible();

  await row.getByRole('button', { name: 'Change Pia Picker' }).click();
  const change = page.getByRole('dialog', { name: 'Change Pia Picker' });
  await change.getByText('Can sign in').click();
  await change.getByRole('button', { name: 'Save changes' }).click();
  await expect(change).toBeHidden();
  await expect(row.getByText('Deactivated')).toBeVisible();
});

test("adds a buyer at a company, whose role then can't change", async ({ page }) => {
  const email = `bea-${Date.now()}@example.com`;
  await page.goto('/users');
  await page.getByRole('button', { name: 'Add user' }).click();
  const dialog = page.getByRole('dialog', { name: 'Add a user' });
  await dialog.getByLabel('Name').fill('Bea Buyer');
  await dialog.getByLabel('Email').fill(email);
  await select(page, dialog, 'Role', 'Customer');
  await dialog.getByLabel('Password', { exact: true }).fill('correct horse battery');
  await dialog.getByRole('button', { name: 'Add user' }).click();
  await expect(dialog.getByText("Choose the buyer's company.")).toBeVisible();

  await dialog.getByRole('combobox', { name: 'Company' }).fill('Sampaguita');
  await page.getByRole('option', { name: /Sampaguita/ }).click();
  await dialog.getByRole('button', { name: 'Add user' }).click();
  await expect(dialog).toBeHidden();

  await page.getByRole('searchbox', { name: 'Search' }).fill(email);
  await expect(page.getByRole('grid', { name: 'Users' }).getByRole('row')).toHaveCount(2); // the header and theirs
  const row = page.getByRole('grid', { name: 'Users' }).getByRole('row').filter({ hasText: email });
  await expect(row.getByText(/Sampaguita/)).toBeVisible();
  await row.getByRole('button', { name: 'Change Bea Buyer' }).click();
  const change = page.getByRole('dialog', { name: 'Change Bea Buyer' });
  await expect(change.getByText(/A buyer at .*Sampaguita/)).toBeVisible();
  await expect(change.getByRole('button', { name: / Role$/ })).toBeHidden();
});

test('keeps the admin from deactivating or re-roling themselves', async ({ page }) => {
  await page.goto(`/users?q=${encodeURIComponent('admin@suki.test')}`);
  const row = page.getByRole('grid', { name: 'Users' }).getByRole('row').filter({ hasText: 'admin@suki.test' });
  await row.getByRole('button', { name: /^Change / }).click();
  const dialog = page.getByRole('dialog', { name: /^Change / });
  await expect(dialog.getByText("You're an admin. Another admin can change your role.")).toBeVisible();
  await expect(dialog.getByText('Can sign in')).toBeHidden();
  await dialog.getByRole('button', { name: 'Cancel' }).click();
});
