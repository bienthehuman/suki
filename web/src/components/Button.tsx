import { cva, type VariantProps } from 'class-variance-authority';
import { LoaderCircle } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button as AriaButton, type ButtonProps as AriaButtonProps } from 'react-aria-components';
import { cn } from '../lib/cn';
import { useDensity } from '../lib/density';

const button = cva(
  'inline-flex items-center justify-center gap-2 rounded-sm border font-medium whitespace-nowrap transition-colors duration-150 ease-out disabled:cursor-not-allowed disabled:opacity-50',
  {
    variants: {
      variant: {
        primary:
          'border-accent bg-accent text-on-accent hover:border-accent-hover hover:bg-accent-hover pressed:bg-accent-hover',
        secondary: 'border-border-strong bg-surface text-fg hover:bg-surface-2 pressed:bg-surface-2',
        ghost: 'border-transparent bg-transparent text-fg hover:bg-surface-2 pressed:bg-surface-2',
        danger: 'border-danger bg-surface text-danger hover:bg-danger-soft pressed:bg-danger-soft',
      },
      size: {
        md: 'h-8 px-3 text-base',
        lg: 'h-10 px-4 text-md',
        xl: 'h-12 px-5 text-md',
      },
    },
    defaultVariants: { variant: 'secondary' },
  },
);

export type ButtonProps = Omit<AriaButtonProps, 'className' | 'children'> &
  VariantProps<typeof button> & {
    children: ReactNode;
    icon?: ReactNode;
    /** Keeps the width and shows a spinner in place of the icon. */
    loading?: boolean;
    className?: string;
  };

const SIZE_FOR = { staff: 'md', customer: 'lg', warehouse: 'xl' } as const;

/** Its height follows the screen's density unless a size is given. */
export function Button({
  variant,
  size,
  icon,
  loading = false,
  className,
  children,
  isDisabled,
  ...props
}: ButtonProps) {
  const density = useDensity();

  return (
    <AriaButton
      {...props}
      isDisabled={isDisabled === true || loading}
      // Not React Aria's isPending: it announces the button by its label, and a button that
      // goes away when its action succeeds (Ship, Submit order) leaves that pointing at nothing.
      aria-busy={loading || undefined}
      className={cn(button({ variant, size: size ?? SIZE_FOR[density] }), className)}
    >
      {loading ? <LoaderCircle aria-hidden className="size-4 animate-spin" /> : icon}
      {children}
    </AriaButton>
  );
}
