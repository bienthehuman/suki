<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Credit\CustomerTransaction;
use App\Domain\Credit\LockedCustomer;
use App\Domain\Orders\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Models\Warehouse;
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
    ) {}

    /**
     * @param  int|null  $customerId  customer users may leave it out: it is always their own company
     * @param  array<int, int>  $lines  productId => qty
     */
    public function handle(?int $customerId, array $lines, User $actor): Order
    {
        $customerId = $this->access->customerFor($actor, $customerId);
        $this->orderLines->check($lines);
        // One warehouse for now. The model supports several; choosing one is not designed yet.
        $warehouse = Warehouse::query()->where('is_active', true)->orderBy('id')->firstOrFail();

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
