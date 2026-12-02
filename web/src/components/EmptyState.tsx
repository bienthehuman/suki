import type { ReactNode } from 'react';

/** What would be here, and the action that adds it when the role can. */
export function EmptyState({ title, children, action }: { title: string; children?: ReactNode; action?: ReactNode }) {
  return (
    <div className="flex flex-col items-start gap-2 rounded-md border border-dashed border-border-strong px-6 py-8">
      <p className="text-md font-semibold text-fg">{title}</p>
      {children !== undefined && <p className="max-w-prose text-fg-muted">{children}</p>}
      {action !== undefined && <div className="mt-2">{action}</div>}
    </div>
  );
}
