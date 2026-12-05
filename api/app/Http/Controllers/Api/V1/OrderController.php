<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Orders\ApproveOrder;
use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\ChangeDraftWarehouse;
use App\Actions\Orders\CreateDraftOrder;
use App\Actions\Orders\OrderAccess;
use App\Actions\Orders\OrderHistory;
use App\Actions\Orders\PackOrder;
use App\Actions\Orders\RejectOrder;
use App\Actions\Orders\ReplaceDraftLines;
use App\Actions\Orders\ShipOrder;
use App\Actions\Orders\SubmitOrder;
use App\Actions\Orders\UnpackOrder;
use App\Domain\Orders\InvalidTransition;
use App\Domain\Orders\StaleDraft;
use App\Domain\Stock\InsufficientStock;
use App\Http\Controllers\Controller;
use App\Http\Pagination\CursorPage;
use App\Http\Requests\Orders\ChangeWarehouseRequest;
use App\Http\Requests\Orders\CreateOrderRequest;
use App\Http\Requests\Orders\ListOrdersRequest;
use App\Http\Requests\Orders\ReasonRequest;
use App\Http\Requests\Orders\ReplaceLinesRequest;
use App\Http\Requests\Orders\SubmitOrderRequest;
use App\Http\Resources\OrderResource;
use App\Http\Resources\OrderSummaryResource;
use App\Http\Resources\PickListResource;
use App\Models\Order;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class OrderController extends Controller
{
    /**
     * Orders, newest first.
     *
     * @response array{data: list<OrderSummaryResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     *
     * @throws AuthorizationException
     */
    public function index(ListOrdersRequest $request, OrderAccess $access): JsonResponse
    {
        Gate::authorize('viewAny', Order::class);
        $orders = $access->visible($this->actor($request))->with('customer')->orderByDesc('id');

        if ($request->has('status')) {
            $orders->where('status', $request->string('status')->toString());
        }

        if ($request->has('customer_id')) {
            $orders->where('customer_id', $request->integer('customer_id'));
        }

        return CursorPage::respond($request, $orders, OrderSummaryResource::class);
    }

    /**
     * One order.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function show(Request $request, int $order, OrderAccess $access): OrderResource
    {
        return new OrderResource($access->find($this->actor($request), $order, 'view'));
    }

    /**
     * What happened to an order, oldest first, from the audit log.
     *
     * Anyone who can see the order. Customers see staff by role only, and nothing about picking or returns;
     * return events are for sales managers and admins. `action` is the order's move (`order.approved`),
     * or `order.unpacked`, `invoice.voided`, `invoice.paid`, `invoice.unpaid`, `pick_list.claimed`,
     * `pick_list.assigned` (`reference` names the picker), `return.recorded`, `return.approved` or
     * `return.rejected` (`reference` is the invoice or return number).
     *
     * @response array{data: list<array{id: int, at: string, action: string, actor_name: string|null, actor_role: string|null, from: string|null, to: string|null, reason: string|null, reference: string|null}>}
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function history(Request $request, int $order, OrderHistory $history): JsonResponse
    {
        return new JsonResponse(['data' => $history->handle($order, $this->actor($request))]);
    }

    /**
     * Create a draft.
     *
     * @throws AuthorizationException
     */
    public function store(CreateOrderRequest $request, CreateDraftOrder $create): JsonResponse
    {
        $customerId = $request->has('customer_id') ? $request->integer('customer_id') : null;

        return (new OrderResource($create->handle($customerId, $request->lines(), $this->actor($request))))->response()->setStatusCode(201);
    }

    /**
     * Replace a draft's lines.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     * @throws StaleDraft
     */
    public function lines(ReplaceLinesRequest $request, int $order, ReplaceDraftLines $replace): OrderResource
    {
        return new OrderResource($replace->handle($order, $request->integer('version'), $request->lines(), $this->actor($request)));
    }

    /**
     * Move a draft to another warehouse.
     *
     * Reps, sales managers and admins. Its stock will be reserved and picked there. Moving it to the warehouse it is already in changes nothing.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     * @throws StaleDraft
     */
    public function warehouse(ChangeWarehouseRequest $request, int $order, ChangeDraftWarehouse $change): OrderResource
    {
        return new OrderResource($change->handle($order, $request->integer('version'), $request->integer('warehouse_id'), $this->actor($request)));
    }

    /**
     * Submit a draft.
     *
     * Reserves stock, fixes the prices and checks credit. The order comes back `approved` or `pending_approval`.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InsufficientStock
     * @throws InvalidTransition
     * @throws StaleDraft
     */
    public function submit(SubmitOrderRequest $request, int $order, SubmitOrder $submit): OrderResource
    {
        return new OrderResource($submit->handle($order, $request->integer('version'), $this->actor($request)));
    }

    /**
     * Approve an order waiting for credit approval.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function approve(Request $request, int $order, ApproveOrder $approve): OrderResource
    {
        return new OrderResource($approve->handle($order, $this->actor($request)));
    }

    /**
     * Reject an order waiting for credit approval.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function reject(ReasonRequest $request, int $order, RejectOrder $reject): OrderResource
    {
        return new OrderResource($reject->handle($order, $request->string('reason')->toString(), $this->actor($request)));
    }

    /**
     * Cancel an order that has not shipped.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     * @throws StaleDraft
     */
    public function cancel(ReasonRequest $request, int $order, CancelOrder $cancel): OrderResource
    {
        return new OrderResource($cancel->handle($order, $request->string('reason')->toString(), $this->actor($request)));
    }

    /**
     * Mark a fully picked order packed.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     * @throws ValidationException
     */
    public function pack(Request $request, int $order, PackOrder $pack): PickListResource
    {
        return new PickListResource($pack->handle($order, $this->actor($request)));
    }

    /**
     * Reopen a packed order to fix a pick.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function unpack(Request $request, int $order, UnpackOrder $unpack): PickListResource
    {
        return new PickListResource($unpack->handle($order, $this->actor($request)));
    }

    /**
     * Ship a packed order.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function ship(Request $request, int $order, ShipOrder $ship): PickListResource
    {
        return new PickListResource($ship->handle($order, $this->actor($request)));
    }
}
