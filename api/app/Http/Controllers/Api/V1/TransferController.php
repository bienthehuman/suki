<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Transfers\CancelTransfer;
use App\Actions\Transfers\CreateTransfer;
use App\Actions\Transfers\ReceiveTransfer;
use App\Actions\Transfers\ShipTransfer;
use App\Actions\Transfers\TransferAccess;
use App\Domain\Orders\InvalidTransition;
use App\Domain\Stock\InsufficientStock;
use App\Http\Controllers\Controller;
use App\Http\Pagination\CursorPage;
use App\Http\Requests\Orders\ReasonRequest;
use App\Http\Requests\Transfers\CreateTransferRequest;
use App\Http\Requests\Transfers\ListTransfersRequest;
use App\Http\Requests\Transfers\ReceiveTransferRequest;
use App\Http\Resources\TransferResource;
use App\Models\StockTransfer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class TransferController extends Controller
{
    /**
     * Transfers, newest first, without lines.
     *
     * Admins see all; warehouse staff those leaving or arriving at their warehouse.
     *
     * @response array{data: list<TransferResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     *
     * @throws AuthorizationException
     */
    public function index(ListTransfersRequest $request, TransferAccess $access): JsonResponse
    {
        Gate::authorize('viewAny', StockTransfer::class);
        $transfers = $access->visible($this->actor($request))->orderByDesc('id');

        if ($request->has('status')) {
            $transfers->where('status', $request->string('status')->toString());
        }

        return CursorPage::respond($request, $transfers, TransferResource::class);
    }

    /**
     * One transfer with its lines.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function show(Request $request, int $transfer, TransferAccess $access): TransferResource
    {
        return new TransferResource($access->find($this->actor($request), $transfer, 'view')->load('lines.product'));
    }

    /**
     * Plan a transfer. Admin only. It reserves nothing: shipping checks what is there.
     *
     * @throws AuthorizationException
     */
    public function store(CreateTransferRequest $request, CreateTransfer $create): JsonResponse
    {
        $transfer = $create->handle($request->integer('from_warehouse_id'), $request->integer('to_warehouse_id'), $request->lines(), $this->actor($request));

        return (new TransferResource($transfer->load('lines.product')))->response()->setStatusCode(201);
    }

    /**
     * Ship it: the goods leave the source warehouse.
     *
     * Staff of the source warehouse. 409 `insufficient-stock` lists every line that orders have taken the stock for.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InsufficientStock
     * @throws InvalidTransition
     */
    public function ship(Request $request, int $transfer, ShipTransfer $ship): TransferResource
    {
        return new TransferResource($ship->handle($transfer, $this->actor($request))->load('lines.product'));
    }

    /**
     * Receive it: what arrived goes on the destination's shelves.
     *
     * Staff of the destination warehouse. Give `qty` for every line; less than was shipped needs a `reason` and is recorded as lost. More is refused.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function receive(ReceiveTransferRequest $request, int $transfer, ReceiveTransfer $receive): TransferResource
    {
        [$received, $reasons] = $request->received();

        return new TransferResource($receive->handle($transfer, $received, $reasons, $this->actor($request))->load('lines.product'));
    }

    /**
     * Cancel a transfer that hasn't shipped. Admin only.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function cancel(ReasonRequest $request, int $transfer, CancelTransfer $cancel): TransferResource
    {
        return new TransferResource($cancel->handle($transfer, $request->string('reason')->toString(), $this->actor($request))->load('lines.product'));
    }
}
