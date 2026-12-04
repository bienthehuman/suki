import { Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '../../components/Badge';
import { Banner } from '../../components/Banner';
import { Button } from '../../components/Button';
import { CheckboxField } from '../../components/CheckboxField';
import { DataTable, type ColumnDef } from '../../components/DataTable';
import { EmptyState } from '../../components/EmptyState';
import { FormDialog } from '../../components/FormDialog';
import { TextField } from '../../components/TextField';
import { useSaveWarehouse } from '../../lib/admin';
import { ApiProblem } from '../../lib/api';
import { useWarehouses } from '../../lib/stock';
import { usePageTitle } from '../../lib/title';
import type { Warehouse } from '../../lib/types';

/** Warehouses. A new one gets a stock row for every product; an inactive one takes no new orders. */
export function Warehouses() {
  usePageTitle('Warehouses');
  const warehouses = useWarehouses();
  const columns: ColumnDef<Warehouse>[] = [
    { id: 'code', label: 'Code', render: (w) => <code className="font-mono text-sm">{w.code}</code> },
    {
      id: 'name',
      label: 'Warehouse',
      isRowHeader: true,
      render: (w) => (
        <span className="flex flex-wrap items-center gap-2">
          {w.name}
          {!w.is_active && <Badge tone="neutral">Not taking orders</Badge>}
        </span>
      ),
    },
    { id: 'edit', label: 'Change', render: (w) => <WarehouseDialog warehouse={w} /> },
  ];

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="flex flex-col gap-1">
          <h1 className="text-xl font-semibold">Warehouses</h1>
          <p className="text-fg-muted">
            An inactive warehouse takes no new orders or transfers; work already there carries on.
          </p>
        </div>
        <WarehouseDialog warehouse={null} />
      </div>
      {warehouses.isError ? (
        <Banner
          tone="danger"
          title="The warehouses couldn't be loaded."
          action={<Button onPress={() => void warehouses.refetch()}>Retry</Button>}
        >
          {warehouses.error instanceof ApiProblem ? warehouses.error.detail : ''}
        </Banner>
      ) : (
        <DataTable
          label="Warehouses"
          columns={columns}
          rows={warehouses.data}
          empty={<EmptyState title="No warehouses yet." />}
        />
      )}
    </div>
  );
}

function WarehouseDialog({ warehouse }: { warehouse: Warehouse | null }) {
  const save = useSaveWarehouse();
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [active, setActive] = useState(true);

  return (
    <FormDialog
      trigger={
        warehouse === null ? (
          <Button variant="primary" icon={<Plus aria-hidden className="size-4" />}>
            Add warehouse
          </Button>
        ) : (
          <Button
            variant="ghost"
            icon={<Pencil aria-hidden className="size-4" />}
            aria-label={`Change ${warehouse.name}`}
          >
            Change
          </Button>
        )
      }
      title={warehouse === null ? 'Add a warehouse' : `Change ${warehouse.name}`}
      submit={warehouse === null ? 'Add warehouse' : 'Save changes'}
      onOpen={() => {
        setCode(warehouse?.code ?? '');
        setName(warehouse?.name ?? '');
        setActive(warehouse?.is_active ?? true);
      }}
      onSubmit={() =>
        save.mutateAsync({
          id: warehouse?.id ?? null,
          input: { code: code.trim(), name: name.trim(), ...(warehouse === null ? {} : { is_active: active }) },
        })
      }
    >
      {(problem) => (
        <>
          <div className="grid gap-4 sm:grid-cols-3">
            <TextField
              label="Code"
              hint="Letters, digits, dashes."
              isRequired
              value={code}
              onChange={setCode}
              error={problem?.field('code')}
            />
            <div className="sm:col-span-2">
              <TextField label="Name" isRequired value={name} onChange={setName} error={problem?.field('name')} />
            </div>
          </div>
          {warehouse !== null && (
            <CheckboxField isSelected={active} onChange={setActive}>
              Taking orders
            </CheckboxField>
          )}
          {problem?.field('is_active') !== undefined && (
            <Banner tone="danger" title={problem.field('is_active') ?? ''} />
          )}
        </>
      )}
    </FormDialog>
  );
}
