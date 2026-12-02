import { cn } from '../lib/cn';

/** Stands in for content of the same shape while it loads. */
export function Skeleton({ className }: { className?: string }) {
  return <div aria-hidden className={cn('h-4 animate-pulse rounded-sm bg-surface-2', className)} />;
}
