/**
 * Money typed by a person, to and from the API's centavos (docs/API.md). Text only: no
 * floating point, so "0.29" is 29 centavos and never 28.999…. This converts a format; the
 * client still never adds, multiplies or rounds money.
 */
export function parsePesos(text: string): number | null {
  const clean = text.trim().replace(/^₱\s*/, '').replaceAll(',', '');
  const match = /^(\d{1,7})(?:\.(\d{1,2}))?$/.exec(clean);
  if (match === null) return null;
  return Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));
}

/** 31388 → "313.88", for an input to start from. */
export function pesosText(centavos: number): string {
  const s = String(centavos).padStart(3, '0');
  return `${s.slice(0, -2)}.${s.slice(-2)}`;
}
