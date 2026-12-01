<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Auth\Permission;
use App\Domain\Invoices\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/** Records a payment received outside the system. It only lowers exposure, so it needs no customer lock. */
final class MarkInvoicePaid
{
    public function __construct(private readonly InvoiceAccess $access, private readonly AuditLogger $audit) {}

    public function handle(int $invoiceId, User $actor): Invoice
    {
        $seen = $this->access->find($actor, $invoiceId, Permission::InvoicesMarkPaid);

        return DB::transaction(function () use ($seen, $actor): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($seen->id);
            InvoiceAccess::expect($invoice, 'marked paid', InvoiceStatus::Open, InvoiceStatus::Overdue);
            $invoice->forceFill(['paid_at' => now(), 'paid_recorded_by' => $actor->id])->save();
            $this->audit->record('invoice.paid', $invoice, $actor, ['paid_at' => null], ['paid_at' => $invoice->paid_at?->toIso8601ZuluString()]);

            return $invoice;
        }, attempts: 3);
    }
}
