<?php

declare(strict_types=1);

namespace App\Actions\PickLists;

use App\Auth\Permission;
use App\Auth\Role;
use App\Domain\Orders\OrderStatus;
use App\Models\PickList;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A manager gives a list to a picker, taking it from whoever had it. */
final class AssignPickList
{
    public function __construct(private readonly PickListAccess $access, private readonly AuditLogger $audit) {}

    public function handle(int $listId, int $userId, User $actor): PickList
    {
        $seen = $this->access->find($actor, $listId, Permission::PickListsAssign);
        $picker = User::query()->where('role', Role::Warehouse)->where('warehouse_id', $seen->warehouse_id)->where('is_active', true)->find($userId)
            ?? throw ValidationException::withMessages(['user_id' => "Choose an active picker from the list's warehouse."]);

        return DB::transaction(function () use ($seen, $picker, $actor): PickList {
            [, $list] = $this->access->lock($seen, [OrderStatus::Approved, OrderStatus::Picking]);
            $before = $list->assigned_to;
            $list->forceFill(['assigned_to' => $picker->id])->save();
            $this->audit->record('pick_list.assigned', $list, $actor, ['assigned_to' => $before], ['assigned_to' => $picker->id]);

            return $list;
        }, attempts: 3);
    }
}
