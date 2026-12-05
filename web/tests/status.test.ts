// @vitest-environment node
import { expect, it } from 'vitest';
import { STATUS_TONES, type Subject } from '../src/lib/status';
import { designDoc, tableAfter } from './doc';

it('gives every status the tone in the docs/DESIGN_SYSTEM.md status table', () => {
  const tones: Record<string, string> = {
    Neutral: 'neutral',
    Warning: 'warning',
    Info: 'info',
    'Accent (success)': 'accent',
    Danger: 'danger',
  };
  const subjects: Subject[] = ['order', 'pickList', 'invoice', 'transfer', 'return', 'import'];
  const documented: Record<Subject, Record<string, string>> = {
    order: {},
    pickList: {},
    invoice: {},
    transfer: {},
    return: {},
    import: {},
  };

  for (const [tone = '', ...cells] of tableAfter(designDoc(), '### Status tones')) {
    cells.forEach((cell, i) => {
      for (const m of cell.matchAll(/`([a-z_]+)`/g)) {
        documented[subjects[i]!][m[1]!] = tones[tone]!;
      }
    });
  }

  expect(STATUS_TONES).toEqual(documented);
});
