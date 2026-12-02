<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Catalog\UpdateWarehouse;
use App\Http\Controllers\Controller;
use App\Http\Pagination\CursorPage;
use App\Http\Requests\Catalog\PageRequest;
use App\Http\Requests\Catalog\WarehouseRequest;
use App\Http\Resources\WarehouseResource;
use App\Models\Warehouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class WarehouseController extends Controller
{
    /**
     * Warehouses. Staff only.
     *
     * @response array{data: list<WarehouseResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     *
     * @throws AuthorizationException
     */
    public function index(PageRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Warehouse::class);

        return CursorPage::respond($request, Warehouse::query(), WarehouseResource::class);
    }

    /**
     * Add a warehouse. Every product gets a stock row in it.
     *
     * @throws AuthorizationException
     */
    public function store(WarehouseRequest $request, CreateWarehouse $create): JsonResponse
    {
        return (new WarehouseResource($create->handle($request->warehouse(), $this->actor($request))))->response()->setStatusCode(201);
    }

    /**
     * Rename or deactivate a warehouse.
     *
     * An inactive warehouse takes no new orders; what is already there carries on. One warehouse always stays active.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function update(WarehouseRequest $request, int $warehouse, UpdateWarehouse $update): WarehouseResource
    {
        return new WarehouseResource($update->handle($warehouse, [...$request->warehouse(), 'is_active' => $request->boolean('is_active')], $this->actor($request)));
    }
}
