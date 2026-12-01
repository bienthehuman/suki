<?php

declare(strict_types=1);

namespace App\Actions\PickLists;

use App\Actions\Orders\MoveOrder;
use App\Auth\Permission;
use App\Domain\Orders\BarcodeMismatch;
use App\Domain\Orders\OrderStatus;
use App\Models\PickList;
use App\Models\PickListLine;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Records units taken from the shelf, checked against the scanned barcode. Adds to
 * what was picked before. No stock moves: the goods are still in the warehouse.
 */
final class RecordPick
{
    public function __construct(private readonly PickListAccess $access, private readonly MoveOrder $move, private readonly AuditLogger $audit) {}

    public function handle(int $listId, int $lineId, string $barcode, int $qty, User $actor): PickList
    {
        $seen = $this->access->find($actor, $listId, Permission::PickListsWork);

        return DB::transaction(function () use ($seen, $lineId, $barcode, $qty, $actor): PickList {
            [$order, $list] = $this->access->lock($seen, [OrderStatus::Approved, OrderStatus::Picking]);

            if ($list->assigned_to !== $actor->id) {
                throw new AuthorizationException; // claim it first
            }

            /** @var PickListLine $line */
            $line = $list->lines()->findOrFail($lineId);

            if (Str::upper(trim($barcode)) !== $line->orderLine->product->barcode) {
                throw new BarcodeMismatch("That is not {$line->orderLine->product->sku}.");
            }

            $left = $line->qty_to_pick - $line->qty_picked;

            if ($qty < 1 || $qty > $left) {
                throw ValidationException::withMessages(['qty' => "Pick between 1 and {$left}."]);
            }

            if ($order->status === OrderStatus::Approved) {
                $this->move->handle($order, OrderStatus::Picking, 'RecordPick', $actor);
            }

            $line->forceFill(['qty_picked' => $line->qty_picked + $qty, 'picked_by' => $actor->id, 'picked_at' => now()])->save();
            $this->audit->record('pick_list.picked', $list, $actor, after: ['line_id' => $line->id, 'qty' => $qty, 'qty_picked' => $line->qty_picked]);

            return $list;
        }, attempts: 3);
    }
}
