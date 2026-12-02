/** Money as the API formats it. The client never does money arithmetic (docs/API.md). */
export type MoneyValue = { amount: number; formatted: string };

export function Money({ value, className }: { value: MoneyValue; className?: string }) {
  return (
    <span data-amount={value.amount} className={`tabular ${className ?? ''}`.trim()}>
      {value.formatted}
    </span>
  );
}
