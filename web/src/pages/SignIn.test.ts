import { expect, it } from 'vitest';
import { safeNext } from './SignIn';

it('returns only to paths inside the app after signing in', () => {
  expect(safeNext('/orders?status=draft')).toBe('/orders?status=draft');
  expect(safeNext(null)).toBeNull();
  expect(safeNext('https://evil.example')).toBeNull();
  expect(safeNext('//evil.example/x')).toBeNull();
  expect(safeNext('/login?next=/x')).toBeNull();
});
