import { ArrowLeft, Download, FileUp } from 'lucide-react';
import { useState } from 'react';
import { FileTrigger } from 'react-aria-components';
import { Link } from 'react-router';
import { Banner } from '../../components/Banner';
import { Button } from '../../components/Button';
import { EmptyState } from '../../components/EmptyState';
import { Skeleton } from '../../components/Skeleton';
import { StatusBadge } from '../../components/StatusBadge';
import { ApiProblem, download } from '../../lib/api';
import { dateTime } from '../../lib/format';
import { TEMPLATE, useImportProducts, useImports } from '../../lib/imports';
import { usePageTitle } from '../../lib/title';
import type { ImportRun } from '../../lib/types';

const count = new Intl.NumberFormat('en-PH');

/** Upload a product CSV; the worker imports it while this page follows along (admins). */
export function ImportProducts() {
  usePageTitle('Import products');
  const [file, setFile] = useState<File | null>(null);
  const start = useImportProducts();
  const runs = useImports();
  const problem = start.error instanceof ApiProblem ? start.error : null;

  const saveTemplate = () => {
    const url = URL.createObjectURL(new Blob([TEMPLATE], { type: 'text/csv' }));
    const link = Object.assign(document.createElement('a'), { href: url, download: 'products-template.csv' });
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 10_000);
  };

  return (
    <div className="flex flex-col gap-5">
      <Link to="/products" className="inline-flex items-center gap-1 self-start">
        <ArrowLeft aria-hidden className="size-4" />
        Products
      </Link>
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold">Import products</h1>
        <p className="max-w-prose text-fg-muted">
          Add or change many products at once from a CSV file. A row whose SKU exists changes that product; any other
          row adds one. Rows with a problem are skipped and listed in a report you can download.
        </p>
      </div>

      <section aria-labelledby="file-heading" className="flex max-w-prose flex-col gap-3">
        <h2 id="file-heading" className="text-lg font-semibold">
          The file
        </h2>
        <p>
          The first row names the columns, in any order: <code className="font-mono text-sm">sku</code>,{' '}
          <code className="font-mono text-sm">barcode</code>, <code className="font-mono text-sm">name</code>,{' '}
          <code className="font-mono text-sm">unit</code>, <code className="font-mono text-sm">base_price</code> (in
          pesos, like 1250.00) and <code className="font-mono text-sm">reorder_point</code>. Save it from your
          spreadsheet as CSV UTF-8. Up to 10,000 rows.
        </p>
        <Button
          variant="ghost"
          className="self-start"
          icon={<Download aria-hidden className="size-4" />}
          onPress={saveTemplate}
        >
          Download a template
        </Button>
        <form
          className="flex flex-wrap items-center gap-3"
          onSubmit={(e) => {
            e.preventDefault();
            if (file !== null) start.mutate(file, { onSuccess: () => setFile(null) });
          }}
        >
          <FileTrigger acceptedFileTypes={['.csv', 'text/csv']} onSelect={(list) => setFile(list?.[0] ?? null)}>
            <Button icon={<FileUp aria-hidden className="size-4" />}>Choose a CSV file</Button>
          </FileTrigger>
          <span className="text-fg-muted" aria-live="polite">
            {file === null ? 'No file chosen' : file.name}
          </span>
          <Button type="submit" variant="primary" isDisabled={file === null} loading={start.isPending}>
            Import
          </Button>
        </form>
        {problem !== null && (
          <Banner tone="danger" title="The file wasn't accepted.">
            {problem.field('file') ?? problem.detail}
          </Banner>
        )}
      </section>

      <section aria-labelledby="runs-heading" className="flex flex-col gap-3">
        <h2 id="runs-heading" className="text-lg font-semibold">
          Recent imports
        </h2>
        {runs.isError ? (
          <Banner
            tone="danger"
            title="The imports couldn't be loaded."
            action={<Button onPress={() => void runs.refetch()}>Retry</Button>}
          >
            {runs.error instanceof ApiProblem ? runs.error.detail : ''}
          </Banner>
        ) : runs.data === undefined ? (
          <div aria-busy="true" className="flex flex-col gap-2">
            <Skeleton className="w-full" />
            <Skeleton className="w-full" />
          </div>
        ) : runs.data.data.length === 0 ? (
          <EmptyState title="Nothing imported yet." />
        ) : (
          <ol
            aria-label="Recent imports"
            className="flex flex-col divide-y divide-border rounded-md border border-border bg-surface"
          >
            {runs.data.data.map((r) => (
              <Run key={r.id} run={r} />
            ))}
          </ol>
        )}
      </section>
    </div>
  );
}

function Run({ run: r }: { run: ImportRun }) {
  const [failed, setFailed] = useState(false);
  const done = r.imported_rows + r.failed_rows;

  return (
    <li className="flex flex-col gap-2 px-4 py-3" aria-label={r.file_name ?? `Import ${r.id}`}>
      <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <p className="flex flex-wrap items-center gap-2">
          <span className="font-medium">{r.file_name ?? `Import ${r.id}`}</span>
          <StatusBadge subject="import" status={r.status} />
        </p>
        <span className="text-sm text-fg-muted">
          {r.created_by_name}, <time dateTime={r.created_at}>{dateTime(r.created_at)}</time>
        </span>
      </div>
      {r.status === 'failed' && r.error !== null && <p className="text-danger-text">{r.error}</p>}
      {r.status === 'running' && (
        <p>
          {count.format(done)} of {count.format(r.total_rows)} rows done
        </p>
      )}
      {(r.status === 'completed' || (r.status === 'failed' && done > 0)) && (
        <p>
          {count.format(r.imported_rows)} imported
          {r.failed_rows > 0 && `, ${count.format(r.failed_rows)} skipped`} of {count.format(r.total_rows)} rows
        </p>
      )}
      {r.has_error_report && (
        <div className="flex flex-wrap items-center gap-3">
          <Button
            icon={<Download aria-hidden className="size-4" />}
            className="self-start"
            onPress={() =>
              void download(`/imports/${r.id}/errors`, `import-${r.id}-skipped-rows.csv`).then(
                () => setFailed(false),
                () => setFailed(true),
              )
            }
          >
            Download the skipped rows
          </Button>
          {failed && <span className="text-danger-text">The report couldn't be downloaded. Try again.</span>}
        </div>
      )}
    </li>
  );
}
