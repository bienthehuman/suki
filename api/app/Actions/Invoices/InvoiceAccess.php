<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Actions\Orders\OrderAccess;
use App\Auth\Permission;
use App\Domain\Invoices\InvoiceStatus;
use App\Domain\Orders\InvalidTransition;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/** Who may touch which invoice: whoever can see its order. One outside that scope looks missing. */
final class InvoiceAccess
{
    public function __construct(private readonly OrderAccess $orders) {}

    public function find(User $actor, int $invoiceId, Permission $permission): Invoice
    {
        $invoice = $this->visible($actor)->findOrFail($invoiceId);

        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }

        return $invoice;
    }

    /** @return Builder<Invoice> */
    public function visible(User $actor): Builder
    {
        return Invoice::query()->whereIn('order_id', $this->orders->visible($actor)->select('id'));
    }

    /** Refuses the change unless the invoice, locked by the caller, is in one of these statuses. */
    public static function expect(Invoice $invoice, string $change, InvoiceStatus ...$allowed): void
    {
        if (! in_array($invoice->status(), $allowed, true)) {
            throw new InvalidTransition("An invoice that is {$invoice->status()->value} can't be {$change}.", ['status' => $invoice->status()->value]);
        }
    }
}
