<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Actions\Credit\CustomerTransaction;
use App\Auth\Permission;
use App\Domain\Invoices\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Audit\AuditLogger;

/** Correction. The debt comes back, so it takes the customer lock. */
final class UnmarkInvoicePaid
{
    public function __construct(private readonly InvoiceAccess $access, private readonly CustomerTransaction $transaction, private readonly AuditLogger $audit) {}

    public function handle(int $invoiceId, User $actor): Invoice
    {
        $seen = $this->access->find($actor, $invoiceId, Permission::InvoicesUnmarkPaid);

        return $this->transaction->run($seen->order->customer_id, function () use ($seen, $actor): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($seen->id);
            InvoiceAccess::expect($invoice, 'un-marked paid', InvoiceStatus::Paid);
            $before = ['paid_at' => $invoice->paid_at?->toIso8601ZuluString(), 'paid_recorded_by' => $invoice->paid_recorded_by];
            $invoice->forceFill(['paid_at' => null, 'paid_recorded_by' => null])->save();
            $this->audit->record('invoice.unpaid', $invoice, $actor, $before, ['paid_at' => null, 'paid_recorded_by' => null]);

            return $invoice;
        });
    }
}
