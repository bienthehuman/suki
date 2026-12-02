import { cva } from 'class-variance-authority';
import type { ReactNode } from 'react';

export type Tone = 'neutral' | 'warning' | 'info' | 'accent' | 'danger';

const badge = cva('inline-flex h-5 items-center rounded-full px-2 text-xs font-medium whitespace-nowrap', {
  variants: {
    tone: {
      neutral: 'bg-neutral-soft text-neutral-text',
      warning: 'bg-warning-soft text-warning-text',
      info: 'bg-info-soft text-info-text',
      accent: 'bg-accent-soft text-accent-text',
      danger: 'bg-danger-soft text-danger-text',
    },
  },
});

/** Always carries a word: colour alone never tells the status. */
export function Badge({ tone, children }: { tone: Tone; children: ReactNode }) {
  return <span className={badge({ tone })}>{children}</span>;
}
