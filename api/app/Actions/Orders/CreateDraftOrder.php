<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Credit\CustomerTransaction;
use App\Domain\Credit\LockedCustomer;
use App\Domain\Orders\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Numbers\NextNumber;
use Illuminate\Validation\ValidationException;

final class CreateDraftOrder
{
    public function __construct(
        private readonly OrderAccess $access,
        private readonly OrderLines $orderLines,
        private readonly CustomerTransaction $transaction,
        private readonly NextNumber $number,
        private readonly AuditLogger $audit,
        private readonly HomeWarehouse $home,
    ) {}

    /**
     * @param  int|null  $customerId  customer users may leave it out: it is always their own company
     * @param  array<int, int>  $lines  productId => qty
     */
    public function handle(?int $customerId, array $lines, User $actor): Order
    {
        $customerId = $this->access->customerFor($actor, $customerId);
        $this->orderLines->check($lines);
        // Read before the transaction: on MariaDB a plain read inside it would take its snapshot
        // before the number lock, and a rival's committed number would then refuse ours (error 1020).
        $warehouse = $this->home->for(Customer::query()->findOrFail($customerId)); // D19; a rep can move the draft later

        return $this->transaction->run($customerId, function (LockedCustomer $locked) use ($lines, $warehouse, $actor): Order {
            if (! $locked->customer->is_active) {
                throw ValidationException::withMessages(['customer_id' => 'This customer is not active.']);
            }

            $order = Order::query()->create([
                'number' => $this->number->handle('order'),
                'customer_id' => $locked->customer->id,
                'warehouse_id' => $warehouse->id,
                'status' => OrderStatus::Draft,
                'placed_by' => $actor->id,
            ]);
            $this->orderLines->insert($order, $lines);
            $this->audit->record('order.created', $order, $actor, after: ['number' => $order->number, 'customer_id' => $order->customer_id, 'lines' => $lines]);

            return $order->refresh();
        });
    }
}
