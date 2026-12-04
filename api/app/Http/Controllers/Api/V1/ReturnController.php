<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Returns\ApproveReturn;
use App\Actions\Returns\RecordReturn;
use App\Actions\Returns\RejectReturn;
use App\Actions\Returns\ReturnAccess;
use App\Domain\Orders\InvalidTransition;
use App\Http\Controllers\Controller;
use App\Http\Pagination\CursorPage;
use App\Http\Requests\Orders\ReasonRequest;
use App\Http\Requests\Returns\ListReturnsRequest;
use App\Http\Requests\Returns\RecordReturnRequest;
use App\Http\Requests\Returns\ReturnableRequest;
use App\Http\Resources\ReturnableResource;
use App\Http\Resources\ReturnResource;
use App\Models\OrderReturn;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ReturnController extends Controller
{
    /**
     * Returns, newest first, without lines.
     *
     * Sales managers see all; warehouse staff their warehouse's.
     *
     * @response array{data: list<ReturnResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     *
     * @throws AuthorizationException
     */
    public function index(ListReturnsRequest $request, ReturnAccess $access): JsonResponse
    {
        Gate::authorize('viewAny', OrderReturn::class);
        $returns = $access->visible($this->actor($request))->with(['order.customer', 'recorder'])->orderByDesc('id');
        if ($request->has('status')) {
            $returns->where('status', $request->string('status')->toString());
        }

        return CursorPage::respond($request, $returns, ReturnResource::class);
    }

    /**
     * One return with its lines.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function show(Request $request, int $orderReturn, ReturnAccess $access): ReturnResource
    {
        return new ReturnResource($access->find($this->actor($request), $orderReturn, 'view')->load(['order.customer', 'recorder', 'lines.product']));
    }

    /**
     * Find a shipped order of your warehouse by its number, with what can still come back.
     *
     * Warehouse staff. Any other order is a 404.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function returnable(ReturnableRequest $request, ReturnAccess $access): ReturnableResource
    {
        $order = $access->returnableOrders($this->actor($request))->where('number', $request->string('order_number')->trim()->upper()->toString())->firstOrFail();

        return new ReturnableResource($order->load(['customer', 'lines.product']));
    }

    /**
     * Record goods that came back from a shipped order. Nothing moves until a sales manager approves.
     *
     * Warehouse staff of the order's warehouse. Each line is capped at what was shipped, less what is pending or approved already.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function store(RecordReturnRequest $request, int $order, RecordReturn $record): JsonResponse
    {
        $return = $record->handle($order, $request->lines(), $request->string('reason')->toString(), $this->actor($request));

        return (new ReturnResource($return->load(['order.customer', 'recorder', 'lines.product'])))->response()->setStatusCode(201);
    }

    /**
     * Approve a pending return: the goods go back on the shelf. Sales managers.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function approve(Request $request, int $orderReturn, ApproveReturn $approve): ReturnResource
    {
        return new ReturnResource($approve->handle($orderReturn, $this->actor($request))->load(['order.customer', 'recorder', 'lines.product']));
    }

    /**
     * Reject a pending return, with a reason. Nothing moves. Sales managers.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function reject(ReasonRequest $request, int $orderReturn, RejectReturn $reject): ReturnResource
    {
        return new ReturnResource($reject->handle($orderReturn, $request->string('reason')->toString(), $this->actor($request))->load(['order.customer', 'recorder', 'lines.product']));
    }
}
