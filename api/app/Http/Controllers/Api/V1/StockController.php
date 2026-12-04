<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Stock\AdjustStock;
use App\Actions\Stock\ReceiveStock;
use App\Actions\Stock\RecordCount;
use App\Actions\Stock\ReverseMovement;
use App\Actions\Stock\StockAccess;
use App\Auth\Role;
use App\Domain\Stock\AlreadyReversed;
use App\Domain\Stock\CountBelowReserved;
use App\Domain\Stock\InsufficientStock;
use App\Http\Controllers\Controller;
use App\Http\Pagination\CursorPage;
use App\Http\Requests\Orders\ReasonRequest;
use App\Http\Requests\Stock\AdjustRequest;
use App\Http\Requests\Stock\CountRequest;
use App\Http\Requests\Stock\ListLevelsRequest;
use App\Http\Requests\Stock\ListMovementsRequest;
use App\Http\Requests\Stock\ReceiveRequest;
use App\Http\Resources\StockLevelResource;
use App\Http\Resources\StockMovementResource;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Search\Search;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class StockController extends Controller
{
    /**
     * Stock on hand, reserved and available.
     *
     * Warehouse staff see their own warehouse. `below_reorder` keeps what has less available than its reorder point.
     *
     * @response array{data: list<StockLevelResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     *
     * @throws AuthorizationException
     */
    public function levels(ListLevelsRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', StockMovement::class);
        $actor = $this->actor($request);
        $levels = DB::table('stock_levels')->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->select(['stock_levels.product_id', 'stock_levels.warehouse_id', 'stock_levels.on_hand', 'stock_levels.reserved', 'products.sku', 'products.barcode', 'products.name', 'products.unit', 'products.is_active', 'products.reorder_point'])
            ->orderBy('stock_levels.product_id')->orderBy('stock_levels.warehouse_id');

        if ($actor->role === Role::Warehouse) {
            $levels->where('stock_levels.warehouse_id', $actor->warehouse_id);
        }

        if ($request->filled('search')) {
            Search::apply($levels, $request->string('search')->toString(), ['products.name', 'products.sku', 'products.barcode']);
        }

        if ($request->has('product_id')) {
            $levels->where('stock_levels.product_id', $request->integer('product_id'));
        }

        if ($request->boolean('below_reorder')) {
            $levels->whereRaw('stock_levels.on_hand - stock_levels.reserved < products.reorder_point');
        }

        return CursorPage::respond($request, $levels, StockLevelResource::class);
    }

    /**
     * The stock ledger, oldest first.
     *
     * @response array{data: list<StockMovementResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     *
     * @throws AuthorizationException
     */
    public function movements(ListMovementsRequest $request, StockAccess $access): JsonResponse
    {
        Gate::authorize('viewAny', StockMovement::class);
        $movements = $access->visible($this->actor($request));

        if ($request->has('product_id')) {
            $movements->where('product_id', $request->integer('product_id'));
        }

        return CursorPage::respond($request, $movements, StockMovementResource::class);
    }

    /**
     * Receive goods into your warehouse.
     *
     * @throws AuthorizationException
     */
    public function receive(ReceiveRequest $request, ReceiveStock $receive): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::authorize('receive', StockMovement::class);

        return StockMovementResource::collection($receive->handle($this->warehouse($actor), $request->lines(), $actor))->response()->setStatusCode(201);
    }

    /**
     * Record a cycle count in your warehouse.
     *
     * Posts the differences. Answers with the movements, none if every count matched.
     *
     * @throws AuthorizationException
     * @throws CountBelowReserved
     */
    public function count(CountRequest $request, RecordCount $count): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::authorize('count', StockMovement::class);

        return StockMovementResource::collection($count->handle($this->warehouse($actor), $request->lines(), $actor))->response()->setStatusCode(201);
    }

    /**
     * Adjust stock, with a reason.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InsufficientStock
     */
    public function adjust(AdjustRequest $request, AdjustStock $adjust): JsonResponse
    {
        $movement = $adjust->handle($request->integer('warehouse_id'), $request->integer('product_id'), $request->integer('qty'), $request->string('reason')->toString(), $this->actor($request));

        return (new StockMovementResource($movement))->response()->setStatusCode(201);
    }

    /**
     * Reverse a receipt, count or adjustment.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws AlreadyReversed
     * @throws InsufficientStock
     */
    public function reverse(ReasonRequest $request, int $movement, ReverseMovement $reverse): JsonResponse
    {
        return (new StockMovementResource($reverse->handle($movement, $request->string('reason')->toString(), $this->actor($request))))->response()->setStatusCode(201);
    }

    private function warehouse(User $actor): int
    {
        return $actor->warehouse_id ?? throw new AuthorizationException;
    }
}
