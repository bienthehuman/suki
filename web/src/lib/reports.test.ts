import { expect, it } from 'vitest';
import { monthLabel, recentMonths, waited } from './reports';

it('counts months back from Manila, which is a day ahead of UTC late in the evening', () => {
  // 31 Dec 2026 17:00 UTC is already 1 Jan 2027 in Manila.
  expect(recentMonths(3, new Date('2026-12-31T17:00:00Z'))).toEqual(['2027-01', '2026-12', '2026-11']);
  expect(recentMonths(2, new Date('2026-03-31T15:59:00Z'))).toEqual(['2026-03', '2026-02']);
});

it('heads a column with the short month and year', () => {
  expect(monthLabel('2026-03')).toBe('Mar 2026');
});

it('says how long an order waited in days and hours', () => {
  expect([1, 5, 24, 25, 49, 168].map(waited)).toEqual([
    '1 hour',
    '5 hours',
    '1 day',
    '1 day 1 hour',
    '2 days 1 hour',
    '7 days',
  ]);
});
