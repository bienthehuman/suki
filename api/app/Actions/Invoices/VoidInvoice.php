<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Actions\Credit\CustomerTransaction;
use App\Actions\Orders\LockOrder;
use App\Actions\Orders\MoveOrder;
use App\Actions\Stock\StockAccess;
use App\Auth\Permission;
use App\Domain\Invoices\InvoiceStatus;
use App\Domain\Orders\OrderStatus;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Audit\AuditLogger;

/** Correction: the invoice is kept, marked void, and its order can be invoiced again. A paid one must be un-marked first. */
final class VoidInvoice
{
    public function __construct(
        private readonly InvoiceAccess $access,
        private readonly StockAccess $rules,
        private readonly CustomerTransaction $transaction,
        private readonly LockOrder $lock,
        private readonly MoveOrder $move,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(int $invoiceId, string $reason, User $actor): Invoice
    {
        $seen = $this->access->find($actor, $invoiceId, Permission::InvoicesVoid);
        $reason = $this->rules->reason($reason);

        return $this->transaction->run($seen->order->customer_id, function () use ($seen, $reason, $actor): Invoice {
            $order = $this->lock->handle($seen->order);
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($seen->id);
            InvoiceAccess::expect($invoice, 'voided', InvoiceStatus::Open, InvoiceStatus::Overdue);
            $invoice->forceFill(['voided_at' => now(), 'void_reason' => $reason])->save();
            $this->move->handle($order, OrderStatus::Shipped, 'VoidInvoice', $actor, notes: ['invoice' => $invoice->number, 'reason' => $reason]);
            $this->audit->record('invoice.voided', $invoice, $actor, ['voided_at' => null], ['reason' => $reason]);

            return $invoice;
        });
    }
}
