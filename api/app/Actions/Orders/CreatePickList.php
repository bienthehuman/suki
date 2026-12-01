<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Domain\Orders\PickListStatus;
use App\Models\Order;
use App\Models\PickList;
use Illuminate\Support\Facades\DB;

/** Internal: part of approving an order, in that action's transaction. */
final class CreatePickList
{
    public function handle(Order $order): PickList
    {
        $lines = $order->lines()->orderBy('id')->get();
        $list = PickList::query()->create(['order_id' => $order->id, 'warehouse_id' => $order->warehouse_id, 'status' => PickListStatus::Open, 'created_at' => now()]);

        $rows = [];
        foreach ($lines as $line) {
            $rows[] = ['pick_list_id' => $list->id, 'order_line_id' => $line->id, 'qty_to_pick' => $line->qty];
        }
        DB::table('pick_list_lines')->insert($rows);

        return $list;
    }
}
