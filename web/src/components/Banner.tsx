import { cva } from 'class-variance-authority';
import { CircleAlert, CircleCheck, Info, TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';

type BannerTone = 'info' | 'warning' | 'danger' | 'success';

const banner = cva('flex items-start gap-3 rounded-md px-4 py-3 text-base', {
  variants: {
    tone: {
      info: 'bg-info-soft text-info-text',
      warning: 'bg-warning-soft text-warning-text',
      danger: 'bg-danger-soft text-danger-text',
      success: 'bg-accent-soft text-accent-text',
    },
  },
});

const ICONS = { info: Info, warning: TriangleAlert, danger: CircleAlert, success: CircleCheck };

/** Inline, at the top of the region it concerns. Errors are announced at once; the rest politely. */
export function Banner({
  tone,
  title,
  children,
  action,
}: {
  tone: BannerTone;
  title: string;
  children?: ReactNode;
  action?: ReactNode;
}) {
  const Icon = ICONS[tone];

  return (
    <div role={tone === 'danger' ? 'alert' : 'status'} className={banner({ tone })}>
      <Icon aria-hidden className="mt-0.5 size-4 shrink-0" />
      <div className="flex min-w-0 flex-1 flex-col gap-1">
        <p className="font-semibold">{title}</p>
        {children !== undefined && <div>{children}</div>}
      </div>
      {action}
    </div>
  );
}
