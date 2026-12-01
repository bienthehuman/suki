<?php

declare(strict_types=1);

namespace App\Actions\PickLists;

use App\Auth\Permission;
use App\Domain\Orders\AlreadyClaimed;
use App\Domain\Orders\OrderStatus;
use App\Models\PickList;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/** A picker takes an unassigned list. Claiming your own again changes nothing. */
final class ClaimPickList
{
    public function __construct(private readonly PickListAccess $access, private readonly AuditLogger $audit) {}

    public function handle(int $listId, User $actor): PickList
    {
        $seen = $this->access->find($actor, $listId, Permission::PickListsWork);

        return DB::transaction(function () use ($seen, $actor): PickList {
            [, $list] = $this->access->lock($seen, [OrderStatus::Approved, OrderStatus::Picking]);

            if ($list->assigned_to === $actor->id) {
                return $list;
            }

            if ($list->assigned_to !== null) {
                throw new AlreadyClaimed('Someone else has this pick list.');
            }

            $list->forceFill(['assigned_to' => $actor->id])->save();
            $this->audit->record('pick_list.claimed', $list, $actor, ['assigned_to' => null], ['assigned_to' => $actor->id]);

            return $list;
        }, attempts: 3);
    }
}
