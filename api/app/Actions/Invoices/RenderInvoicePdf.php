<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Models\Invoice;
use App\Support\Pdf\Gotenberg;

/**
 * An invoice as a printable A4 page: who, when, what and how much, from the order
 * as it was priced at submit. A paid or void invoice says so across the top.
 * Made on request, never stored: it always matches the invoice as it stands.
 */
final class RenderInvoicePdf
{
    public function __construct(private readonly Gotenberg $pdf) {}

    public function handle(Invoice $invoice): string
    {
        $invoice->loadMissing(['order.customer', 'order.lines.product']);

        return $this->pdf->fromHtml(view('invoices.pdf', ['invoice' => $invoice, 'order' => $invoice->order])->render());
    }
}
