import { Eye, EyeOff } from 'lucide-react';
import { useState } from 'react';
import {
  Button as AriaButton,
  FieldError,
  Input,
  Label,
  Text,
  TextField as AriaTextField,
  type TextFieldProps as AriaTextFieldProps,
} from 'react-aria-components';
import { cn } from '../lib/cn';

export type TextFieldProps = Omit<AriaTextFieldProps, 'className'> & {
  label: string;
  hint?: string;
  /** A message from the server (a 422's field error), shown below the field. */
  error?: string | undefined;
  placeholder?: string;
  className?: string;
};

export const inputClass =
  'h-8 w-full rounded-sm border border-border-strong bg-surface px-2.5 text-base text-fg placeholder:text-fg-subtle invalid:border-danger disabled:cursor-not-allowed disabled:bg-surface-2 disabled:text-fg-subtle pointer-coarse:h-11 pointer-coarse:text-md';

/** Label above, hint and error below, linked to the input for screen readers. */
export function TextField({ label, hint, error, placeholder, className, type, ...props }: TextFieldProps) {
  const [shown, setShown] = useState(false);
  const password = type === 'password';

  return (
    <AriaTextField
      {...props}
      {...(type !== undefined && { type: password && shown ? 'text' : type })}
      isInvalid={error !== undefined || props.isInvalid === true}
      className={cn('flex flex-col gap-1', className)}
    >
      <Label className="text-base font-medium text-fg-muted">{label}</Label>
      <div className="relative">
        <Input {...(placeholder !== undefined && { placeholder })} className={cn(inputClass, password && 'pr-10')} />
        {password && (
          <AriaButton
            aria-label={shown ? 'Hide password' : 'Show password'}
            onPress={() => setShown((s) => !s)}
            className="absolute inset-y-0 right-0 flex w-9 items-center justify-center rounded-sm text-fg-muted hover:text-fg"
          >
            {shown ? <EyeOff aria-hidden className="size-4" /> : <Eye aria-hidden className="size-4" />}
          </AriaButton>
        )}
      </div>
      {hint !== undefined && (
        <Text slot="description" className="text-sm text-fg-subtle">
          {hint}
        </Text>
      )}
      <FieldError className="text-sm text-danger">{error}</FieldError>
    </AriaTextField>
  );
}
