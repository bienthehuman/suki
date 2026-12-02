import type { Page } from '@playwright/test';

export const ROLES = ['customer', 'sales_rep', 'sales_manager', 'warehouse', 'admin'] as const;
export type Role = (typeof ROLES)[number];

/** The demo password (DEMO_PASSWORD in api/.env.example). */
export const PASSWORD = process.env.DEMO_PASSWORD ?? 'password';

export const session = (role: Role) => `e2e/.auth/${role}.json`;

export async function signIn(page: Page, email: string, password = PASSWORD) {
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in' }).click();
}
