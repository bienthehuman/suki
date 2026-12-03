import { useState, type ReactNode } from 'react';
import { Dialog, DialogTrigger, Form, Heading, Modal, ModalOverlay } from 'react-aria-components';
import { ApiProblem } from '../lib/api';
import { Banner } from './Banner';
import { Button } from './Button';
import { TextField } from './TextField';

type Props = {
  /** The button that opens it, named for the record and the consequence. */
  trigger: ReactNode;
  title: string;
  /** What will happen, in a sentence. */
  consequence: string;
  /** The confirming button: "Cancel order SO-2026-000123". */
  confirm: string;
  onConfirm: (reason: string) => Promise<unknown>;
  /** Red for what removes or blocks; the accent for what restores. */
  tone?: 'danger' | 'primary';
};

/**
 * Confirms a destructive action and asks for the reason the API requires
 * (docs/DESIGN_SYSTEM.md › UX states, "Confirm destructive"). Built on the native dialog
 * semantics React Aria gives Modal, so focus stays inside until it closes.
 */
export function ReasonDialog({ trigger, title, consequence, confirm, onConfirm, tone = 'danger' }: Props) {
  const [reason, setReason] = useState('');
  const [error, setError] = useState<ApiProblem | null>(null);
  const [busy, setBusy] = useState(false);

  return (
    <DialogTrigger onOpenChange={(open) => open || (setReason(''), setError(null))}>
      {trigger}
      <ModalOverlay isDismissable className="fixed inset-0 z-30 flex items-start justify-center bg-fg/40 p-4 pt-24">
        <Modal className="w-full max-w-md rounded-md border border-border bg-surface p-6 shadow-float">
          <Dialog role="alertdialog" className="outline-none">
            {({ close }) => (
              <Form
                validationBehavior="aria"
                onSubmit={(e) => {
                  e.preventDefault();
                  setBusy(true);
                  setError(null);
                  onConfirm(reason.trim())
                    .then(close)
                    .catch((err: unknown) => setError(err instanceof ApiProblem ? err : null))
                    .finally(() => setBusy(false));
                }}
                className="flex flex-col gap-4"
              >
                <Heading slot="title" className="text-lg font-semibold">
                  {title}
                </Heading>
                <p className="text-fg-muted">{consequence}</p>
                {error !== null && error.status !== 422 && (
                  <Banner tone="danger" title="It couldn't be done.">
                    {error.detail}
                  </Banner>
                )}
                <TextField
                  label="Reason"
                  hint="Kept with the record and in the audit log."
                  isRequired
                  autoFocus
                  maxLength={255}
                  value={reason}
                  onChange={setReason}
                  error={error?.status === 422 ? error.field('reason') : undefined}
                />
                <div className="flex flex-wrap justify-end gap-3">
                  <Button onPress={close}>Keep it</Button>
                  <Button type="submit" variant={tone} loading={busy} isDisabled={reason.trim() === ''}>
                    {confirm}
                  </Button>
                </div>
              </Form>
            )}
          </Dialog>
        </Modal>
      </ModalOverlay>
    </DialogTrigger>
  );
}
