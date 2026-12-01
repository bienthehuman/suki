<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Orders\CreateDraftOrder;
use App\Actions\Orders\OrderAccess;
use App\Actions\Orders\ReplaceDraftLines;
use App\Actions\Orders\SubmitOrder;
use App\Auth\Permission;
use App\Domain\Orders\InvalidTransition;
use App\Domain\Orders\StaleDraft;
use App\Domain\Stock\InsufficientStock;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\CreateOrderRequest;
use App\Http\Requests\Orders\ReplaceLinesRequest;
use App\Http\Requests\Orders\SubmitOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OrderController extends Controller
{
    /**
     * One order.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function show(Request $request, int $order, OrderAccess $access): OrderResource
    {
        return new OrderResource($access->find($this->actor($request), $order, Permission::OrdersView));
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

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
