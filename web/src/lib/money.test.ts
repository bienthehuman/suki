import { expect, it } from 'vitest';
import { parsePesos, pesosText } from './money';

it.each([
  ['313.88', 31388],
  ['₱1,234.5', 123450],
  ['0.29', 29],
  ['7', 700],
  [' 12.05 ', 1205],
])('reads %s as %i centavos, exactly', (text, centavos) => {
  expect(parsePesos(text)).toBe(centavos);
});

it.each(['', 'abc', '1.234', '-5', '1e3', '12.3.4', '99999999'])('refuses %j', (text) => {
  expect(parsePesos(text)).toBeNull();
});

it('writes centavos back as an input value, and the two agree', () => {
  expect([pesosText(31388), pesosText(5), pesosText(0), pesosText(100000)]).toEqual([
    '313.88',
    '0.05',
    '0.00',
    '1000.00',
  ]);
  for (const c of [0, 1, 29, 99, 100, 31388, 999_999_999]) expect(parsePesos(pesosText(c))).toBe(c);
});
