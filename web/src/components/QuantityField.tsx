import { Minus, Plus } from 'lucide-react';
import { Button as AriaButton, Group, Input, NumberField } from 'react-aria-components';
import { cn } from '../lib/cn';
import { useDensity } from '../lib/density';

const MAX_QTY = 1_000_000; // StockAccess::MAX_QTY in the API

type Props = {
  /** Read by screen readers: "Quantity of Bukang Liwayway rice, 5 kg". */
  label: string;
  value: number;
  onChange: (qty: number) => void;
  min?: number;
  isDisabled?: boolean;
};

/** −, the number, +. Typing always works; the limits match the API's (docs/DESIGN_SYSTEM.md › Components). */
export function QuantityField({ label, value, onChange, min = 1, isDisabled = false }: Props) {
  const density = useDensity();
  const size = density === 'staff' ? 'h-8' : density === 'customer' ? 'h-10' : 'h-12';
  const step =
    'flex w-9 items-center justify-center text-fg-muted hover:bg-surface-2 hover:text-fg disabled:opacity-40';

  return (
    <NumberField
      aria-label={label}
      value={value}
      minValue={min}
      maxValue={MAX_QTY}
      step={1}
      isDisabled={isDisabled}
      formatOptions={{ maximumFractionDigits: 0, useGrouping: false }}
      onChange={(qty) => Number.isFinite(qty) && onChange(qty)}
      className="inline-flex"
    >
      <Group className={cn('inline-flex overflow-hidden rounded-sm border border-border-strong bg-surface', size)}>
        <AriaButton slot="decrement" className={step}>
          <Minus aria-hidden className="size-4" />
        </AriaButton>
        <Input className="tabular w-14 border-x border-border bg-surface text-center text-fg" />
        <AriaButton slot="increment" className={step}>
          <Plus aria-hidden className="size-4" />
        </AriaButton>
      </Group>
    </NumberField>
  );
}
