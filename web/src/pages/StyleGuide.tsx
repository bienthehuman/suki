import { Plus, RotateCw } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Badge } from '../components/Badge';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { Code } from '../components/Code';
import { DataTable, type ColumnDef } from '../components/DataTable';
import { EmptyState } from '../components/EmptyState';
import { Money } from '../components/Money';
import { Skeleton } from '../components/Skeleton';
import { StatusBadge } from '../components/StatusBadge';
import { TextField } from '../components/TextField';
import { ThemeSwitcher } from '../components/ThemeSwitcher';
import { COLOR_TOKENS, PAIRS, contrast } from '../lib/contrast';
import { STATUS_TONES, type Subject } from '../lib/status';

/**
 * Every token, component and state in the design system (docs/DESIGN_SYSTEM.md), in
 * the current theme. The first page the axe gate runs, in light and dark.
 */
export function StyleGuide() {
  useEffect(() => {
    document.title = 'Style guide · Suki';
  }, []);

  return (
    <div className="mx-auto flex max-w-6xl flex-col gap-12 px-6 py-8">
      <header className="flex flex-wrap items-center justify-between gap-4">
        <div className="flex flex-col gap-1">
          <h1 className="text-xl font-semibold">Style guide</h1>
          <p className="text-fg-muted">The tokens, components and states every Suki screen is built from.</p>
        </div>
        <ThemeSwitcher />
      </header>

      <Section title="Colour">
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
          {COLOR_TOKENS.map((token) => (
            <li key={token} className="flex flex-col gap-1.5">
              <span className="h-12 rounded-md border border-border" style={{ background: `var(--${token})` }} />
              <code className="font-mono text-sm">--{token}</code>
            </li>
          ))}
        </ul>
        <Contrast />
      </Section>

      <Section title="Type">
        <div className="flex flex-col gap-3">
          {(
            [
              ['text-2xl font-bold', '2xl, 24/32, 700', '₱128,450.00'],
              ['text-xl font-semibold', 'xl, 21/28, 600', 'Orders waiting for approval'],
              ['text-lg font-semibold', 'lg, 18/26, 600', 'Pick list for SO-2026-000123'],
              ['text-md', 'md, 16/24', 'Body on customer and warehouse screens.'],
              ['text-base', 'base, 14/20', 'Body, fields and buttons on staff screens.'],
              ['text-sm', 'sm, 13/18', 'Dense table cells and hints.'],
              ['text-xs font-medium', 'xs, 12/16, 500', 'Badges and footnotes'],
            ] as const
          ).map(([cls, name, sample]) => (
            <div key={name} className="flex flex-wrap items-baseline gap-x-6 gap-y-1">
              <span className="w-36 shrink-0 text-sm text-fg-subtle">{name}</span>
              <span className={cls}>{sample}</span>
            </div>
          ))}
          <div className="flex flex-wrap items-baseline gap-x-6 gap-y-1">
            <span className="w-36 shrink-0 text-sm text-fg-subtle">Codes, mono</span>
            <span className="font-mono">RICE-101 · 2000000000017 · O0 Il1</span>
          </div>
          <div className="flex flex-wrap items-baseline gap-x-6 gap-y-1">
            <span className="w-36 shrink-0 text-sm text-fg-subtle">Tabular figures</span>
            <span className="tabular flex flex-col text-right">
              <span>1,111.11</span>
              <span>8,000.00</span>
            </span>
          </div>
        </div>
      </Section>

      <Section title="Space and shape">
        <div className="flex flex-col gap-2">
          {(['w-1', 'w-2', 'w-3', 'w-4', 'w-5', 'w-6', 'w-8', 'w-10', 'w-12', 'w-16'] as const).map((w) => (
            <div key={w} className="flex items-center gap-4">
              <span className="w-16 text-sm text-fg-subtle">{w.replace('w-', 'space-')}</span>
              <span className={`h-3 rounded-sm bg-accent ${w}`} />
            </div>
          ))}
        </div>
        <div className="flex flex-wrap gap-6">
          <div className="flex size-24 items-center justify-center rounded-sm border border-border-strong bg-surface text-sm">
            radius-sm
          </div>
          <div className="flex size-24 items-center justify-center rounded-md border border-border bg-surface text-sm">
            radius-md
          </div>
          <div className="flex size-24 items-center justify-center rounded-md border border-border bg-surface text-sm shadow-float">
            shadow-float
          </div>
        </div>
      </Section>

      <Section title="Buttons">
        <div className="flex flex-col gap-4">
          {(['primary', 'secondary', 'ghost', 'danger'] as const).map((variant) => (
            <div key={variant} className="flex flex-wrap items-center gap-3">
              <span className="w-24 text-sm text-fg-subtle">{variant}</span>
              <Button variant={variant} icon={<Plus aria-hidden className="size-4" />}>
                {variant === 'danger' ? 'Cancel order' : 'Add product'}
              </Button>
              <Button variant={variant} isDisabled>
                Disabled
              </Button>
              <Button variant={variant} loading>
                Saving
              </Button>
            </div>
          ))}
          <div className="flex flex-wrap items-center gap-3">
            <span className="w-24 text-sm text-fg-subtle">sizes</span>
            <Button variant="primary">Staff, 32px</Button>
            <Button variant="primary" size="lg">
              Customer, 40px
            </Button>
            <Button variant="primary" size="xl">
              Warehouse, 48px
            </Button>
          </div>
        </div>
      </Section>

      <Section title="Fields">
        <div className="grid max-w-3xl gap-6 sm:grid-cols-2">
          <TextField label="Customer name" placeholder="Alon Minimart" />
          <TextField label="Email" type="email" hint="We send order updates here." />
          <TextField label="Quantity" defaultValue="0" error="The quantity must be between 1 and 1,000,000." />
          <TextField label="SKU" defaultValue="RICE-101" isDisabled />
          <TextField label="Password" type="password" defaultValue="correct horse" />
        </div>
      </Section>

      <Section title="Status badges">
        <div className="flex flex-col gap-3">
          {(Object.keys(STATUS_TONES) as Subject[]).map((subject) => (
            <div key={subject} className="flex flex-wrap items-center gap-2">
              <span className="w-24 text-sm text-fg-subtle">{subject}</span>
              {Object.keys(STATUS_TONES[subject]).map((status) => (
                <StatusBadge key={status} subject={subject} status={status} />
              ))}
            </div>
          ))}
          <div className="flex flex-wrap items-center gap-2">
            <span className="w-24 text-sm text-fg-subtle">stock</span>
            <Badge tone="warning">Low stock</Badge>
            <Badge tone="danger">Out of stock</Badge>
          </div>
        </div>
      </Section>

      <Section title="Banners">
        <div className="flex max-w-3xl flex-col gap-3">
          <Banner tone="info" title="Prices are fixed when you submit.">
            Until then, the price list can change.
          </Banner>
          <Banner tone="warning" title="This order is over the credit limit.">
            A sales manager will review it before it is picked.
          </Banner>
          <Banner tone="danger" title="2 lines can't be reserved.">
            Change the quantities marked below, or remove those lines.
          </Banner>
          <Banner tone="success" title="Order SO-2026-000123 submitted." />
        </div>
      </Section>

      <Section title="Table">
        <SampleTable />
      </Section>

      <Section title="Codes and money">
        <div className="flex flex-wrap items-center gap-8">
          <Code>SO-2026-000123</Code>
          <Code>2000000000017</Code>
          <Money value={{ amount: 12845000, formatted: '₱128,450.00' }} className="text-lg font-semibold" />
        </div>
      </Section>

      <Section title="States">
        <div className="grid gap-6 lg:grid-cols-2">
          <State name="Loading">
            <div className="flex flex-col gap-3">
              <Skeleton className="w-1/3" />
              <Skeleton className="w-full" />
              <Skeleton className="w-2/3" />
            </div>
          </State>
          <State name="Empty">
            <EmptyState title="No orders yet" action={<Button variant="primary">Browse the catalog</Button>}>
              Orders you place appear here, newest first.
            </EmptyState>
          </State>
          <State name="Error">
            <Banner
              tone="danger"
              title="The orders couldn't be loaded."
              action={<Button icon={<RotateCw aria-hidden className="size-4" />}>Retry</Button>}
            >
              The server didn't answer. Your filters are kept.
            </Banner>
          </State>
          <State name="Conflict: stale draft">
            <Banner tone="warning" title="Someone else changed this order." action={<Button>Reload</Button>}>
              Reload it to see their changes before you submit.
            </Banner>
          </State>
          <State name="Forbidden">
            <EmptyState title="You don't have access to this." action={<a href="/">Go to your start page</a>} />
          </State>
          <State name="Not found">
            <EmptyState title="There's nothing here." action={<a href="/">Go to your start page</a>}>
              It may have been removed, or the link is wrong.
            </EmptyState>
          </State>
        </div>
      </Section>
    </div>
  );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="flex flex-col gap-4">
      <h2 className="border-b border-border pb-2 text-lg font-semibold">{title}</h2>
      {children}
    </section>
  );
}

function State({ name, children }: { name: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-2">
      <h3 className="text-sm font-medium text-fg-subtle">{name}</h3>
      {children}
    </div>
  );
}

/** Measures every promised pair in the theme on screen, from the computed colours. */
function Contrast() {
  const [ratios, setRatios] = useState<number[]>([]);

  useEffect(() => {
    const probe = document.createElement('span');
    document.body.append(probe);
    const resolve = (token: string) => {
      probe.style.color = `var(--${token})`;
      return getComputedStyle(probe).color;
    };
    const measure = () => setRatios(PAIRS.map(([fg, bg]) => contrast(resolve(fg), resolve(bg))));
    measure();
    const observer = new MutationObserver(measure);
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    const media = matchMedia('(prefers-color-scheme: dark)');
    media.addEventListener('change', measure);

    return () => {
      observer.disconnect();
      media.removeEventListener('change', measure);
      probe.remove();
    };
  }, []);

  return (
    <DataTable
      label="Measured contrast in this theme"
      rows={
        ratios.length === 0
          ? undefined
          : PAIRS.map(([fg, bg, need], i) => ({ id: `${fg}/${bg}`, fg, bg, need, ratio: ratios[i] ?? 0 }))
      }
      empty={null}
      columns={[
        {
          id: 'pair',
          label: 'Pair',
          isRowHeader: true,
          render: (r) => (
            <span className="inline-flex items-center gap-2">
              {r.need >= 4.5 ? (
                <span
                  className="rounded-sm border border-border px-1.5 font-semibold"
                  style={{ color: `var(--${r.fg})`, background: `var(--${r.bg})` }}
                >
                  Aa
                </span>
              ) : (
                // A 3:1 pair is for outlines and icons, so its sample is an outline, not text.
                <span
                  aria-hidden
                  className="block h-5 w-8 rounded-sm border-2"
                  style={{ borderColor: `var(--${r.fg})`, background: `var(--${r.bg})` }}
                />
              )}
              <code className="font-mono text-sm">
                --{r.fg} on --{r.bg}
              </code>
            </span>
          ),
        },
        { id: 'ratio', label: 'Ratio', numeric: true, render: (r) => r.ratio.toFixed(2) },
        { id: 'need', label: 'Needed', numeric: true, render: (r) => r.need },
        {
          id: 'result',
          label: 'Result',
          render: (r) => (
            <Badge tone={r.ratio >= r.need ? 'accent' : 'danger'}>{r.ratio >= r.need ? 'Pass' : 'Fail'}</Badge>
          ),
        },
      ]}
    />
  );
}

type Line = { id: number; sku: string; name: string; qty: number; price: string; status: string };

const LINES: Line[] = [
  { id: 1, sku: 'RICE-101', name: 'Bukang Liwayway rice, 5 kg', qty: 12, price: '₱330.40', status: 'approved' },
  {
    id: 2,
    sku: 'COIL-302',
    name: 'Hardin ni Aya cooking oil, 12 x 950 ml',
    qty: 4,
    price: '₱1,000.20',
    status: 'pending_approval',
  },
  {
    id: 3,
    sku: 'SARD-203',
    name: 'Dalampasigan sardines in tomato sauce, 48 x 155 g',
    qty: 30,
    price: '₱997.50',
    status: 'shipped',
  },
];

const COLUMNS: ColumnDef<Line>[] = [
  { id: 'sku', label: 'SKU', render: (l) => <code className="font-mono text-sm whitespace-nowrap">{l.sku}</code> },
  { id: 'name', label: 'Product', isRowHeader: true, render: (l) => l.name },
  { id: 'qty', label: 'Qty', numeric: true, render: (l) => l.qty },
  { id: 'price', label: 'Unit price', numeric: true, render: (l) => l.price },
  { id: 'status', label: 'Status', render: (l) => <StatusBadge subject="order" status={l.status} /> },
];

function SampleTable() {
  return (
    <div className="grid gap-6">
      <DataTable label="Loaded" columns={COLUMNS} rows={LINES} empty={null} />
      <div className="grid gap-6 lg:grid-cols-2">
        <DataTable label="Loading" columns={COLUMNS.slice(0, 3)} rows={undefined} empty={null} />
        <DataTable
          label="Empty"
          columns={COLUMNS.slice(0, 3)}
          rows={[]}
          empty={<EmptyState title="No lines yet">Add products from the catalog.</EmptyState>}
        />
      </div>
    </div>
  );
}
