import { useState, type ReactNode } from 'react';
import { Dialog, DialogTrigger, Form, Heading, Modal, ModalOverlay } from 'react-aria-components';
import { ApiProblem } from '../lib/api';
import { Banner } from './Banner';
import { Button } from './Button';

type Props = {
  trigger: ReactNode;
  title: string;
  submit: string;
  /** The fields; given the API's last 422, so each can show its own message. */
  children: (problem: ApiProblem | null) => ReactNode;
  /** Resolve to close; reject with an ApiProblem to show it. */
  onSubmit: () => Promise<unknown>;
  /** Fields are reset from the record each time the dialog opens. */
  onOpen?: () => void;
};

/**
 * A short form that needs protected focus (docs/DESIGN_SYSTEM.md › Components, Dialog):
 * add or change one record. Field errors show under their fields; anything else above.
 */
export function FormDialog({ trigger, title, submit, children, onSubmit, onOpen }: Props) {
  const [problem, setProblem] = useState<ApiProblem | null>(null);
  const [busy, setBusy] = useState(false);

  return (
    <DialogTrigger
      onOpenChange={(open) => {
        setProblem(null);
        if (open) onOpen?.();
      }}
    >
      {trigger}
      <ModalOverlay
        isDismissable
        className="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-fg/40 p-4 pt-16"
      >
        <Modal className="w-full max-w-lg rounded-md border border-border bg-surface p-6 shadow-float">
          <Dialog className="outline-none">
            {({ close }) => (
              <Form
                validationBehavior="aria"
                onSubmit={(e) => {
                  e.preventDefault();
                  setBusy(true);
                  setProblem(null);
                  onSubmit()
                    .then(close)
                    .catch((err: unknown) => setProblem(err instanceof ApiProblem ? err : null))
                    .finally(() => setBusy(false));
                }}
                className="flex flex-col gap-4"
              >
                <Heading slot="title" className="text-lg font-semibold">
                  {title}
                </Heading>
                {problem !== null && problem.status !== 422 && (
                  <Banner tone="danger" title="It couldn't be saved.">
                    {problem.detail}
                  </Banner>
                )}
                {children(problem)}
                <div className="flex flex-wrap justify-end gap-3">
                  <Button onPress={close}>Cancel</Button>
                  <Button type="submit" variant="primary" loading={busy}>
                    {submit}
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
