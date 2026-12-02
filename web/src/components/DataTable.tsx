import type { ReactNode } from 'react';
import { Cell, Column, Row, Table, TableBody, TableHeader } from 'react-aria-components';
import { cn } from '../lib/cn';
import { Skeleton } from './Skeleton';

export type ColumnDef<T> = {
  id: string;
  label: string;
  render: (row: T) => ReactNode;
  /** Numbers and money: right-aligned, tabular figures. */
  numeric?: boolean;
  isRowHeader?: boolean;
};

type Props<T extends { id: number | string }> = {
  label: string;
  columns: ColumnDef<T>[];
  rows: T[] | undefined;
  /** Shown when the list loaded and is empty. */
  empty: ReactNode;
};

/**
 * The main component: a sticky header, right-aligned numbers, and skeleton rows while
 * loading. Below 768px each row becomes a stacked card with the same fields in the same
 * order (docs/DESIGN_SYSTEM.md › Layout); only one of the two is ever displayed.
 */
export function DataTable<T extends { id: number | string }>({ label, columns, rows, empty }: Props<T>) {
  const align = (numeric?: boolean) => (numeric === true ? 'text-right tabular' : 'text-left');
  const loading = (
    <div className="flex flex-col gap-3 p-3">
      {[0, 1, 2].map((i) => (
        <Skeleton key={i} className="h-4 w-full" />
      ))}
    </div>
  );

  return (
    <div className="rounded-md border border-border bg-surface">
      <div className="hidden overflow-x-auto md:block">
        <Table aria-label={label} className="w-full border-collapse text-base">
          <TableHeader className="sticky top-0 bg-surface-2">
            {columns.map((c) => (
              <Column
                key={c.id}
                isRowHeader={c.isRowHeader === true}
                className={cn('h-9 px-3 text-sm font-semibold whitespace-nowrap text-fg-muted', align(c.numeric))}
              >
                {c.label}
              </Column>
            ))}
          </TableHeader>
          <TableBody
            renderEmptyState={() =>
              rows === undefined ? <span className="sr-only">Loading</span> : <div className="p-4">{empty}</div>
            }
          >
            {(rows ?? []).map((row) => (
              <Row
                key={row.id}
                id={row.id}
                className="h-9 border-t border-border hover:bg-surface-2 selected:bg-accent-soft"
              >
                {columns.map((c) => (
                  <Cell key={c.id} className={cn('px-3 py-1.5', align(c.numeric))}>
                    {c.render(row)}
                  </Cell>
                ))}
              </Row>
            ))}
          </TableBody>
        </Table>
        {rows === undefined && <div className="border-t border-border">{loading}</div>}
      </div>

      <div className="md:hidden">
        {rows === undefined && loading}
        {rows?.length === 0 && <div className="p-4">{empty}</div>}
        {rows !== undefined && rows.length > 0 && (
          <ul aria-label={label} className="divide-y divide-border">
            {rows.map((row) => (
              <li key={row.id}>
                <dl className="grid grid-cols-3 gap-x-4 gap-y-1 p-3">
                  {columns.map((c) => (
                    <div key={c.id} className="contents">
                      <dt className="text-sm text-fg-muted">{c.label}</dt>
                      <dd className={cn('col-span-2 min-w-0', c.numeric === true && 'tabular')}>{c.render(row)}</dd>
                    </div>
                  ))}
                </dl>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}
