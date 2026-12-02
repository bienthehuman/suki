import type { Page } from '@playwright/test';

export const ROLES = ['customer', 'sales_rep', 'sales_manager', 'warehouse', 'admin'] as const;
export type Role = (typeof ROLES)[number];

/** A buyer at a second company (Alon Minimart, ordering from the south warehouse), so tests on phones and desktops never share a cart. */
export const ACCOUNTS = [...ROLES, 'customer2'] as const;
export type Account = (typeof ACCOUNTS)[number];

/** The demo password (DEMO_PASSWORD in api/.env.example). */
export const PASSWORD = process.env.DEMO_PASSWORD ?? 'password';

export const session = (account: Account) => `e2e/.auth/${account}.json`;

export async function signIn(page: Page, email: string, password = PASSWORD) {
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in' }).click();
}
