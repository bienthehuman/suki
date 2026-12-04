import { useQuery } from '@tanstack/react-query';
import { ChevronsUpDown } from 'lucide-react';
import { useState } from 'react';
import { Button as AriaButton, ComboBox, Input, Label, ListBox, ListBoxItem, Popover } from 'react-aria-components';
import { api } from '../lib/api';
import { inputClass } from './TextField';
import type { Customer, Page } from '../lib/types';
import { useDebounced } from '../lib/useDebounced';
import { useDensity } from '../lib/density';
import { cn } from '../lib/cn';

/** A rep's own customers, searched on the server. Only the customers the API lets them see appear. */
export function CustomerPicker({
  value,
  onChange,
  label = 'Ordering for',
  placeholder = 'Search your customers',
}: {
  value: number | null;
  onChange: (id: number | null) => void;
  label?: string;
  placeholder?: string;
}) {
  const density = useDensity();
  const [text, setText] = useState('');
  const search = useDebounced(text);
  const customers = useQuery({
    queryKey: ['customers', 'picker', search],
    queryFn: () =>
      api<Page<Customer>>('GET', `/customers?limit=20${search === '' ? '' : `&search=${encodeURIComponent(search)}`}`),
  });
  const items = customers.data?.data ?? [];

  return (
    <ComboBox
      selectedKey={value}
      onSelectionChange={(key) => onChange(key === null ? null : Number(key))}
      inputValue={text}
      onInputChange={setText}
      items={items}
      allowsEmptyCollection
      menuTrigger="focus"
      className="flex w-full max-w-md flex-col gap-1"
    >
      <Label className="text-base font-medium text-fg-muted">{label}</Label>
      <div className="relative">
        <Input placeholder={placeholder} className={cn(inputClass(density), 'pr-9')} />
        <AriaButton className="absolute inset-y-0 right-0 flex w-9 items-center justify-center text-fg-muted">
          <ChevronsUpDown aria-hidden className="size-4" />
        </AriaButton>
      </div>
      <Popover className="w-(--trigger-width) rounded-md border border-border bg-surface shadow-float">
        <ListBox
          className="max-h-72 overflow-auto p-1 outline-none"
          renderEmptyState={() => (
            <p className="p-3 text-fg-muted">{customers.isPending ? 'Searching…' : 'No customers match.'}</p>
          )}
        >
          {(c: Customer) => (
            <ListBoxItem
              id={c.id}
              textValue={c.name}
              className="flex cursor-default items-center justify-between gap-3 rounded-sm px-3 py-2 outline-none focus:bg-surface-2 selected:bg-accent-soft selected:text-accent-text"
            >
              <span>{c.name}</span>
              <code className="font-mono text-sm text-fg-subtle">{c.code}</code>
            </ListBoxItem>
          )}
        </ListBox>
      </Popover>
    </ComboBox>
  );
}
