<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Actions\Credit\CustomerTransaction;
use App\Actions\Orders\LockOrder;
use App\Actions\Orders\MoveOrder;
use App\Actions\Orders\OrderAccess;
use App\Auth\Permission;
use App\Domain\Credit\LockedCustomer;
use App\Domain\Invoices\AlreadyInvoiced;
use App\Domain\Orders\OrderStatus;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Numbers\NextNumber;

/** Moves the debt from the order to an invoice, under the customer lock so a credit check sees one or the other. */
final class InvoiceOrder
{
    public function __construct(
        private readonly OrderAccess $access,
        private readonly CustomerTransaction $transaction,
        private readonly LockOrder $lock,
        private readonly MoveOrder $move,
        private readonly NextNumber $number,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(int $orderId, User $actor): Invoice
    {
        $seen = $this->access->find($actor, $orderId, Permission::OrdersInvoice);

        return $this->transaction->run($seen->customer_id, function (LockedCustomer $locked) use ($seen, $actor): Invoice {
            $order = $this->lock->handle($seen);

            if ($order->status === OrderStatus::Invoiced) {
                throw new AlreadyInvoiced;
            }
            $number = $this->number->handle('invoice');

            if (Invoice::query()->where('order_id', $order->id)->whereNull('voided_at')->exists()) {
                throw new AlreadyInvoiced;
            }

            $invoice = Invoice::query()->create([
                'order_id' => $order->id,
                'number' => $number,
                'amount' => $order->total,
                'issued_at' => now(),
                'due_date' => now(Invoice::TIMEZONE)->addDays($locked->customer->payment_terms_days)->toDateString(),
            ]);
            $this->move->handle($order, OrderStatus::Invoiced, 'InvoiceOrder', $actor, notes: ['invoice' => $number]);
            $this->audit->record('invoice.created', $invoice, $actor, after: ['number' => $number, 'order_id' => $order->id, 'amount' => $order->total->centavos, 'due_date' => $invoice->due_date->toDateString()]);

            return $invoice;
        });
    }
}
