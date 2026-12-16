<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\PickLists\AssignPickList;
use App\Actions\PickLists\ClaimPickList;
use App\Actions\PickLists\PickListAccess;
use App\Actions\PickLists\RecordPick;
use App\Actions\PickLists\UnpickLine;
use App\Auth\Role;
use App\Domain\Orders\AlreadyClaimed;
use App\Domain\Orders\BarcodeMismatch;
use App\Domain\Orders\InvalidTransition;
use App\Domain\Orders\PickSource;
use App\Http\Controllers\Controller;
use App\Http\Pagination\CursorPage;
use App\Http\Requests\PickLists\AssignRequest;
use App\Http\Requests\PickLists\ListRequest;
use App\Http\Requests\PickLists\PickRequest;
use App\Http\Resources\PickListResource;
use App\Models\PickList;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class PickListController extends Controller
{
    /**
     * Pick lists, oldest first.
     *
     * @response array{data: list<PickListResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     *
     * @throws AuthorizationException
     */
    public function index(ListRequest $request, PickListAccess $access): JsonResponse
    {
        $actor = $this->actor($request);

        Gate::authorize('viewAny', PickList::class);

        $lists = $access->visible($actor)->with(['order', 'assignee', 'lines.orderLine.product']);

        if ($request->has('status')) {
            $lists->where('status', $request->string('status')->toString());
        }

        match ($request->input('assigned')) {
            'me' => $lists->where('assigned_to', $actor->id),
            'none' => $lists->whereNull('assigned_to'),
            default => null,
        };

        return CursorPage::respond($request, $lists, PickListResource::class);
    }

    /**
     * One pick list.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function show(Request $request, int $list, PickListAccess $access): PickListResource
    {
        return new PickListResource($access->find($this->actor($request), $list, 'view'));
    }

    /**
     * Take an unassigned list.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws AlreadyClaimed
     * @throws InvalidTransition
     */
    public function claim(Request $request, int $list, ClaimPickList $claim): PickListResource
    {
        return new PickListResource($claim->handle($list, $this->actor($request)));
    }

    /**
     * Give a list to a picker.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function assign(AssignRequest $request, int $list, AssignPickList $assign): PickListResource
    {
        return new PickListResource($assign->handle($list, $request->integer('user_id'), $this->actor($request)));
    }

    /**
     * Who a list can be given to: the active warehouse staff of its warehouse, by name.
     *
     * @response array{data: list<array{id: int, name: string}>}
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function pickers(Request $request, int $list, PickListAccess $access): JsonResponse
    {
        $found = $access->find($this->actor($request), $list, 'assign');
        $pickers = User::query()->where('role', Role::Warehouse)->where('warehouse_id', $found->warehouse_id)->where('is_active', true)
            ->orderBy('name')->orderBy('id')->get(['id', 'name']);

        return response()->json(['data' => $pickers->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name])->values()]);
    }

    /**
     * Record a pick.
     *
     * Adds `qty` to the line. The first pick moves the order to `picking`.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws BarcodeMismatch
     * @throws InvalidTransition
     */
    public function pick(PickRequest $request, int $list, int $line, RecordPick $pick): PickListResource
    {
        return new PickListResource($pick->handle($list, $line, $request->string('barcode')->toString(), $request->integer('qty'), $this->actor($request), $request->enum('source', PickSource::class) ?? PickSource::Camera));
    }

    /**
     * Put a line back to nothing picked.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function unpick(Request $request, int $list, int $line, UnpickLine $unpick): PickListResource
    {
        return new PickListResource($unpick->handle($list, $line, $this->actor($request)));
    }
}
