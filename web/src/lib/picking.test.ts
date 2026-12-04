import { expect, it } from 'vitest';
import { remaining, units } from './picking';

it('counts units in words a picker reads at a glance', () => {
  expect([units(1, 'case'), units(6, 'case'), units(0, 'sack')]).toEqual(['1 case', '6 cases', '0 sacks']);
  expect(remaining({ qty_to_pick: 6, qty_picked: 4 })).toBe(2);
});
