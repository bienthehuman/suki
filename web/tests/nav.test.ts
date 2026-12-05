// @vitest-environment node
import { describe, expect, it } from 'vitest';
import type { Role, User } from '../src/lib/auth';
import { sectionsFor, startPath } from '../src/lib/nav';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

/** Each role's permissions, read from the matrix in docs/RBAC.md, the source the API's tests match too. */
function permissionsFromDoc(): Record<Role, string[]> {
  const doc = readFileSync(resolve(import.meta.dirname, '../../docs/RBAC.md'), 'utf8');
  const table = doc.slice(
    doc.indexOf('<!-- permission-matrix:start -->'),
    doc.indexOf('<!-- permission-matrix:end -->'),
  );
  const lines = table.split('\n').filter((l) => l.startsWith('|'));
  const roles = lines[0]!
    .slice(1, -1)
    .split('|')
    .slice(1)
    .map((c) => c.trim()) as Role[];
  const result = Object.fromEntries(roles.map((r) => [r, [] as string[]])) as Record<Role, string[]>;
  for (const line of lines.slice(2)) {
    const [name = '', ...cells] = line
      .slice(1, -1)
      .split('|')
      .map((c) => c.trim());
    cells.forEach((cell, i) => cell === '✓' && result[roles[i]!].push(name.replaceAll('`', '')));
  }
  return result;
}

const user = (role: Role): User => ({
  id: 1,
  name: 'x',
  email: 'x@suki.test',
  role,
  customer_id: null,
  warehouse_id: null,
  permissions: permissionsFromDoc()[role],
});

describe('navigation', () => {
  it.each([
    ['customer', ['Catalog', 'Orders', 'Invoices']],
    ['sales_rep', ['Catalog', 'Orders', 'Invoices', 'Customers', 'Stock']],
    ['sales_manager', ['Approvals', 'Pick lists', 'Orders', 'Invoices', 'Customers', 'Stock', 'Returns', 'Reports']],
    ['warehouse', ['Pick lists', 'Stock', 'Transfers', 'Returns']],
    [
      'admin',
      [
        'Pick lists',
        'Orders',
        'Invoices',
        'Customers',
        'Stock',
        'Transfers',
        'Reports',
        'Products',
        'Price lists',
        'Warehouses',
        'Users',
        'Audit log',
      ],
    ],
  ] as const)('offers a %s exactly their screens', (role, labels) => {
    expect(sectionsFor(user(role)).map((s) => s.label)).toEqual(labels);
  });

  it.each(['customer', 'sales_rep', 'sales_manager', 'warehouse', 'admin'] as const)(
    'starts a %s on a screen they can use',
    (role) => {
      expect(sectionsFor(user(role)).map((s) => s.path)).toContain(startPath(user(role)));
    },
  );
});
