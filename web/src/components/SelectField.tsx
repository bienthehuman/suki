import {
  Button as AriaButton,
  Label,
  ListBox,
  ListBoxItem,
  Popover,
  Select,
  SelectValue,
  Text,
} from 'react-aria-components';
import { cn } from '../lib/cn';
import { useDensity } from '../lib/density';
import { inputClass } from './TextField';

export type SelectOption<K extends string | number> = { id: K; label: string };

/**
 * A short fixed list to choose one from, such as a warehouse or a role. The button is
 * named by its label and its value together, as React Aria does it.
 */
export function SelectField<K extends string | number>({
  label,
  value,
  onChange,
  options,
  error,
  hint,
}: {
  label: string;
  value: K | null;
  onChange: (id: K) => void;
  options: SelectOption<K>[];
  error?: string | undefined;
  hint?: string | undefined;
}) {
  const density = useDensity();
  return (
    <Select
      selectedKey={value}
      onSelectionChange={(k) => {
        const option = options.find((o) => o.id === k);
        if (option !== undefined) onChange(option.id);
      }}
      isInvalid={error !== undefined}
      className="flex flex-col gap-1"
    >
      <Label className="text-base font-medium text-fg-muted">{label}</Label>
      <AriaButton className={cn(inputClass(density), 'text-left')}>
        <SelectValue />
      </AriaButton>
      {hint !== undefined && (
        <Text slot="description" className="text-sm text-fg-muted">
          {hint}
        </Text>
      )}
      {error !== undefined && (
        <Text slot="errorMessage" className="text-sm text-danger">
          {error}
        </Text>
      )}
      <Popover className="w-(--trigger-width) rounded-md border border-border bg-surface shadow-float">
        <ListBox className="p-1 outline-none">
          {options.map((o) => (
            <ListBoxItem
              key={o.id}
              id={o.id}
              className="cursor-default rounded-sm px-3 py-2 outline-none focus:bg-surface-2 selected:bg-accent-soft selected:text-accent-text"
            >
              {o.label}
            </ListBoxItem>
          ))}
        </ListBox>
      </Popover>
    </Select>
  );
}
