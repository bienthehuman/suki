import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

export const designDoc = (): string =>
  readFileSync(resolve(import.meta.dirname, '../../docs/DESIGN_SYSTEM.md'), 'utf8');
export const themeCss = (): string => readFileSync(resolve(import.meta.dirname, '../src/styles/theme.css'), 'utf8');

/** The rows of the markdown table that follows a heading. */
export function tableAfter(doc: string, heading: string): string[][] {
  const start = doc.indexOf(heading);
  if (start === -1) throw new Error(`${heading} not found`);
  const lines = doc.slice(start).split('\n').slice(1);
  const first = lines.findIndex((l) => l.startsWith('|'));
  const rows: string[][] = [];
  for (const line of lines.slice(first + 2)) {
    if (!line.startsWith('|')) break;
    rows.push(
      line
        .slice(1, -1)
        .split('|')
        .map((c) => c.trim()),
    );
  }
  return rows;
}
