import type { Tone } from '../components/Badge';

export type Subject = 'order' | 'pickList' | 'invoice' | 'transfer' | 'return' | 'import';

/** The status tone table in docs/DESIGN_SYSTEM.md (a test compares the two). */
export const STATUS_TONES: Record<Subject, Record<string, Tone>> = {
  order: {
    draft: 'neutral',
    cancelled: 'neutral',
    pending_approval: 'warning',
    approved: 'info',
    picking: 'info',
    packed: 'info',
    shipped: 'info',
    invoiced: 'accent',
    rejected: 'danger',
  },
  pickList: { voided: 'neutral', open: 'info', picked: 'accent' },
  invoice: { void: 'neutral', overdue: 'warning', open: 'info', paid: 'accent' },
  transfer: { cancelled: 'neutral', open: 'info', in_transit: 'info', received: 'accent' },
  return: { pending: 'warning', approved: 'accent', rejected: 'danger' },
  import: { pending: 'neutral', running: 'info', completed: 'accent', failed: 'danger' },
};

/** "pending_approval" → "Pending approval": sentence case, as everywhere in the UI. */
export function statusLabel(status: string): string {
  const words = status.replaceAll('_', ' ');
  return words.charAt(0).toUpperCase() + words.slice(1);
}
