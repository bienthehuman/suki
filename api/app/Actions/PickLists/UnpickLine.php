<?php

declare(strict_types=1);

namespace App\Actions\PickLists;

use App\Auth\Permission;
use App\Domain\Orders\OrderStatus;
use App\Models\PickList;
use App\Models\PickListLine;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Correction: puts a line back to nothing picked. The order stays in picking. */
final class UnpickLine
{
    public function __construct(private readonly PickListAccess $access, private readonly AuditLogger $audit) {}

    public function handle(int $listId, int $lineId, User $actor): PickList
    {
        $seen = $this->access->find($actor, $listId, Permission::PickListsWork);

        return DB::transaction(function () use ($seen, $lineId, $actor): PickList {
            [, $list] = $this->access->lock($seen, [OrderStatus::Picking]);

            if ($list->assigned_to !== $actor->id) {
                throw new AuthorizationException;
            }

            /** @var PickListLine $line */
            $line = $list->lines()->findOrFail($lineId);
            $before = $line->qty_picked;
            $line->forceFill(['qty_picked' => 0, 'picked_by' => null, 'picked_at' => null])->save();
            $this->audit->record('pick_list.unpicked', $list, $actor, ['line_id' => $line->id, 'qty_picked' => $before], ['line_id' => $line->id, 'qty_picked' => 0]);

            return $list;
        }, attempts: 3);
    }
}
