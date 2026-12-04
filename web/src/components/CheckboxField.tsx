import type { ReactNode } from 'react';
import { Checkbox } from 'react-aria-components';

/** A labelled checkbox in the design system's style. */
export function CheckboxField({
  isSelected,
  onChange,
  children,
}: {
  isSelected: boolean;
  onChange: (on: boolean) => void;
  children: ReactNode;
}) {
  return (
    <Checkbox isSelected={isSelected} onChange={onChange} className="group flex min-h-8 items-center gap-2">
      <span
        aria-hidden
        className="flex size-4 items-center justify-center rounded-sm border border-border-strong bg-surface group-selected:border-accent group-selected:bg-accent"
      >
        <span className="hidden size-2 rounded-sm bg-on-accent group-selected:block" />
      </span>
      {children}
    </Checkbox>
  );
}
