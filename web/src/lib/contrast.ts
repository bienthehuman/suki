/** WCAG 2.2 contrast, for the style-guide page and the token tests. */
export function contrast(a: string, b: string): number {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x) as [number, number];
  return (hi + 0.05) / (lo + 0.05);
}

/** Accepts #rrggbb or a computed rgb()/rgba() string. */
export function luminance(color: string): number {
  const channels = color.startsWith('#')
    ? [1, 3, 5].map((i) => parseInt(color.slice(i, i + 2), 16))
    : (color.match(/[\d.]+/g) ?? []).slice(0, 3).map(Number);
  const [r = 0, g = 0, b = 0] = channels.map((c) => {
    const s = c / 255;
    return s <= 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/** Every pairing the design system promises, with the ratio it needs (docs/DESIGN_SYSTEM.md, Measured contrast). */
export const PAIRS: [string, string, number][] = [
  ['fg', 'canvas', 4.5],
  ['fg', 'surface', 4.5],
  ['fg', 'surface-2', 4.5],
  ['fg-muted', 'canvas', 4.5],
  ['fg-muted', 'surface', 4.5],
  ['fg-muted', 'surface-2', 4.5],
  ['fg-subtle', 'canvas', 4.5],
  ['fg-subtle', 'surface', 4.5],
  ['fg-subtle', 'surface-2', 4.5],
  ['on-accent', 'accent', 4.5],
  ['on-accent', 'accent-hover', 4.5],
  ['accent', 'surface', 4.5],
  ['accent', 'canvas', 4.5],
  ['accent-text', 'accent-soft', 4.5],
  ['border-strong', 'surface', 3],
  ['border-strong', 'canvas', 3],
  ['danger-text', 'danger-soft', 4.5],
  ['danger', 'surface', 4.5],
  ['warning-text', 'warning-soft', 4.5],
  ['warning', 'surface', 3],
  ['info-text', 'info-soft', 4.5],
  ['info', 'surface', 4.5],
  ['neutral-text', 'neutral-soft', 4.5],
];

export const COLOR_TOKENS = [
  'canvas',
  'surface',
  'surface-2',
  'border',
  'border-strong',
  'fg',
  'fg-muted',
  'fg-subtle',
  'accent',
  'accent-hover',
  'on-accent',
  'accent-soft',
  'accent-text',
  'danger',
  'danger-soft',
  'danger-text',
  'warning',
  'warning-soft',
  'warning-text',
  'info',
  'info-soft',
  'info-text',
  'neutral-soft',
  'neutral-text',
] as const;
