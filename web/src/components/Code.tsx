import { Check, Copy } from 'lucide-react';
import { useState } from 'react';
import { Button as AriaButton } from 'react-aria-components';

/** A SKU, barcode or document number: monospace, with a copy button. */
export function Code({ children }: { children: string }) {
  const [copied, setCopied] = useState(false);

  return (
    <span className="inline-flex items-center gap-1">
      <code className="font-mono text-sm whitespace-nowrap text-fg">{children}</code>
      <AriaButton
        aria-label={`Copy ${children}`}
        onPress={() => {
          void navigator.clipboard?.writeText(children).then(() => setCopied(true));
          setTimeout(() => setCopied(false), 1500);
        }}
        className="inline-flex size-6 items-center justify-center rounded-sm text-fg-subtle hover:bg-surface-2 hover:text-fg"
      >
        {copied ? <Check aria-hidden className="size-3.5" /> : <Copy aria-hidden className="size-3.5" />}
      </AriaButton>
    </span>
  );
}
