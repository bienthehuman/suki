import { useState, type ReactNode } from 'react';
import { Dialog, DialogTrigger, Heading, Modal, ModalOverlay } from 'react-aria-components';
import { ApiProblem } from '../lib/api';
import { Banner } from './Banner';
import { Button } from './Button';

/** Confirms a destructive action the API takes no reason for, naming its consequence. */
export function ReasonlessConfirm({
  trigger,
  title,
  consequence,
  confirm,
  onConfirm,
}: {
  trigger: ReactNode;
  title: string;
  consequence: string;
  confirm: string;
  onConfirm: () => Promise<unknown>;
}) {
  const [problem, setProblem] = useState<ApiProblem | null>(null);
  const [busy, setBusy] = useState(false);

  return (
    <DialogTrigger onOpenChange={() => setProblem(null)}>
      {trigger}
      <ModalOverlay isDismissable className="fixed inset-0 z-30 flex items-start justify-center bg-fg/40 p-4 pt-24">
        <Modal className="w-full max-w-md rounded-md border border-border bg-surface p-6 shadow-float">
          <Dialog role="alertdialog" className="flex flex-col gap-4 outline-none">
            {({ close }) => (
              <>
                <Heading slot="title" className="text-lg font-semibold">
                  {title}
                </Heading>
                <p className="text-fg-muted">{consequence}</p>
                {problem !== null && (
                  <Banner tone="danger" title="It couldn't be done.">
                    {problem.detail}
                  </Banner>
                )}
                <div className="flex flex-wrap justify-end gap-3">
                  <Button onPress={close}>Keep it</Button>
                  <Button
                    variant="danger"
                    loading={busy}
                    onPress={() => {
                      setBusy(true);
                      onConfirm()
                        .then(close)
                        .catch((e: unknown) => setProblem(e instanceof ApiProblem ? e : null))
                        .finally(() => setBusy(false));
                    }}
                  >
                    {confirm}
                  </Button>
                </div>
              </>
            )}
          </Dialog>
        </Modal>
      </ModalOverlay>
    </DialogTrigger>
  );
}
