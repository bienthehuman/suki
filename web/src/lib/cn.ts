import { extendTailwindMerge } from 'tailwind-merge';

/** Joins classes, later ones winning. Taught Suki's token names, so `text-md` and `text-fg` don't cancel each other. */
const merge = extendTailwindMerge({
  extend: {
    theme: {
      color: [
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
      ],
      text: ['xs', 'sm', 'base', 'md', 'lg', 'xl', '2xl'],
      radius: ['sm', 'md'],
      shadow: ['float'],
    },
  },
});

export function cn(...classes: (string | false | null | undefined)[]): string {
  return merge(classes.filter(Boolean).join(' '));
}
