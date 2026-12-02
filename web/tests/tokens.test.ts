// @vitest-environment node
import { describe, expect, it } from 'vitest';
import { COLOR_TOKENS, PAIRS, contrast } from '../src/lib/contrast';
import { designDoc, tableAfter, themeCss } from './doc';

/** token => [light, dark], from theme.css */
function themeValues(): Record<string, [string, string]> {
  const values: Record<string, [string, string]> = {};
  for (const m of themeCss().matchAll(/--([a-z0-9-]+): light-dark\((#[0-9a-f]{6}), (#[0-9a-f]{6})\);/g)) {
    values[m[1]!] = [m[2]!, m[3]!];
  }
  return values;
}

/** token => [light, dark], from the doc's colour token table; "a / b" cells hold two tokens. */
function docValues(): Record<string, [string, string]> {
  const values: Record<string, [string, string]> = {};
  for (const [tokens = '', light = '', dark = ''] of tableAfter(designDoc(), '## Colour tokens')) {
    const names = [...tokens.matchAll(/`--([a-z0-9-]+)`/g)].map((m) => m[1]!);
    const lights = [...light.matchAll(/#[0-9a-f]{6}/g)].map((m) => m[0]);
    const darks = [...dark.matchAll(/#[0-9a-f]{6}/g)].map((m) => m[0]);
    names.forEach((name, i) => (values[name] = [lights[i]!, darks[i]!]));
  }
  return values;
}

describe('design tokens', () => {
  it('match the colour table in docs/DESIGN_SYSTEM.md, value for value', () => {
    expect(themeValues()).toEqual(docValues());
  });

  it('cover every colour token the components use', () => {
    expect(Object.keys(themeValues()).sort()).toEqual([...COLOR_TOKENS].sort());
  });

  it.each([
    ['light', 0],
    ['dark', 1],
  ] as const)('meet every promised contrast in %s', (_, theme) => {
    const values = themeValues();
    const failures = PAIRS.filter(([fg, bg, need]) => contrast(values[fg]![theme], values[bg]![theme]) < need);

    expect(failures).toEqual([]);
  });

  it('report the ratios the doc publishes', () => {
    const values = themeValues();
    // The first published row: --fg on --canvas / --surface / --surface-2.
    const published = tableAfter(designDoc(), '### Measured contrast')[0]!;
    const measured = (theme: 0 | 1) =>
      ['canvas', 'surface', 'surface-2']
        .map((bg) => contrast(values.fg![theme], values[bg]![theme]).toFixed(1))
        .join(' / ');

    expect([published[1], published[2]]).toEqual([measured(0), measured(1)]);
  });

  it('leave no default Tailwind palette behind', () => {
    for (const ns of ['color', 'font', 'text', 'radius', 'shadow']) {
      expect(themeCss()).toContain(`--${ns}-*: initial;`);
    }
  });
});
