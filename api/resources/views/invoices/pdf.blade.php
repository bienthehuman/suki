@php
    /** @var \App\Models\Invoice $invoice */
    /** @var \App\Models\Order $order */
    $status = $invoice->status();
    $manila = fn ($at) => $at->copy()->timezone('Asia/Manila')->format('j F Y');
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Invoice {{ $invoice->number }}</title>
<style>
    /* Self-contained: the renderer fetches nothing. Print colours, A4 set by the request. */
    * { box-sizing: border-box; }
    body { margin: 0; font: 10.5pt/1.45 "Noto Sans", "DejaVu Sans", "Liberation Sans", Arial, sans-serif; color: #17201b; }
    header { display: flex; justify-content: space-between; align-items: flex-start; gap: 24pt; padding-bottom: 14pt; border-bottom: 1.5pt solid #1d5e3f; }
    .seller { font-size: 16pt; font-weight: 700; color: #1d5e3f; letter-spacing: .02em; }
    .seller small { display: block; font-size: 9pt; font-weight: 400; color: #4b5a52; letter-spacing: 0; }
    h1 { margin: 0; font-size: 18pt; text-align: right; }
    .number { font-family: "DejaVu Sans Mono", "Liberation Mono", monospace; font-size: 11pt; text-align: right; }
    .stamp { display: inline-block; margin-top: 6pt; padding: 2pt 8pt; border: 1.5pt solid; border-radius: 3pt; font-weight: 700; letter-spacing: .08em; }
    .stamp.paid { color: #1d5e3f; }
    .stamp.void { color: #9b1c1c; }
    .stamp.overdue { color: #8a5300; }
    .meta { display: flex; justify-content: space-between; gap: 24pt; margin: 18pt 0; }
    .meta dl { margin: 0; display: grid; grid-template-columns: auto auto; gap: 3pt 14pt; }
    .meta dt { color: #4b5a52; }
    .meta dd { margin: 0; }
    .label { font-size: 8.5pt; text-transform: uppercase; letter-spacing: .08em; color: #4b5a52; margin-bottom: 3pt; }
    .customer { font-size: 12pt; font-weight: 600; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; font-size: 8.5pt; text-transform: uppercase; letter-spacing: .06em; color: #4b5a52; border-bottom: 1pt solid #c9d3cd; padding: 5pt 6pt; }
    td { border-bottom: .5pt solid #e1e7e3; padding: 6pt; vertical-align: top; }
    .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .sku { font-family: "DejaVu Sans Mono", "Liberation Mono", monospace; font-size: 8.5pt; color: #4b5a52; }
    tfoot td { border: 0; padding-top: 4pt; }
    tfoot .total td { font-size: 12pt; font-weight: 700; border-top: 1.5pt solid #17201b; padding-top: 6pt; }
    .void-note { margin-top: 16pt; padding: 8pt 10pt; background: #fbeaea; color: #7a1616; border-radius: 3pt; }
    footer { margin-top: 28pt; font-size: 8.5pt; color: #4b5a52; }
</style>
</head>
<body>
<header>
    <div class="seller">{{ config('app.name') }}<small>A demonstration company. This invoice is not a tax document.</small></div>
    <div>
        <h1>Invoice</h1>
        <div class="number">{{ $invoice->number }}</div>
        @if ($status === \App\Domain\Invoices\InvoiceStatus::Paid)
            <div style="text-align:right"><span class="stamp paid">PAID</span></div>
        @elseif ($status === \App\Domain\Invoices\InvoiceStatus::Void)
            <div style="text-align:right"><span class="stamp void">VOID</span></div>
        @elseif ($status === \App\Domain\Invoices\InvoiceStatus::Overdue)
            <div style="text-align:right"><span class="stamp overdue">OVERDUE</span></div>
        @endif
    </div>
</header>

<div class="meta">
    <div>
        <div class="label">Billed to</div>
        <div class="customer">{{ $order->customer->name }}</div>
        <div class="sku">{{ $order->customer->code }}</div>
    </div>
    <dl>
        <dt>Issued</dt><dd>{{ $manila($invoice->issued_at) }}</dd>
        <dt>Due</dt><dd>{{ $invoice->due_date->format('j F Y') }}</dd>
        <dt>Order</dt><dd class="sku">{{ $order->number }}</dd>
        @if ($invoice->paid_at)
            <dt>Paid</dt><dd>{{ $manila($invoice->paid_at) }}</dd>
        @endif
    </dl>
</div>

<table>
    <thead>
        <tr><th>Item</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Amount</th></tr>
    </thead>
    <tbody>
        @foreach ($order->lines->sortBy('id') as $line)
            <tr>
                <td>{{ $line->product->name }}<br><span class="sku">{{ $line->product->sku }}</span></td>
                <td class="num">{{ $line->qty }} {{ \Illuminate\Support\Str::plural($line->product->unit, $line->qty) }}</td>
                <td class="num">{{ $line->unit_price?->format() }}</td>
                <td class="num">{{ $line->line_total?->format() }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr><td colspan="3" class="num">Subtotal</td><td class="num">{{ $order->subtotal->format() }}</td></tr>
        <tr class="total"><td colspan="3" class="num">Amount due</td><td class="num">{{ $invoice->amount->format() }}</td></tr>
    </tfoot>
</table>

@if ($status === \App\Domain\Invoices\InvoiceStatus::Void)
    <div class="void-note">Voided{{ $invoice->voided_at ? ' on '.$manila($invoice->voided_at) : '' }}: {{ $invoice->void_reason }}. Nothing is owed on it.</div>
@endif

<footer>Payment terms: {{ $order->customer->payment_terms_days }} days. Prices are those in force when the order was submitted.</footer>
</body>
</html>
