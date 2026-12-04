<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\AddPriceListItem;
use App\Actions\Catalog\CreatePriceList;
use App\Actions\Catalog\RemovePriceListItem;
use App\Actions\Catalog\UpdatePriceList;
use App\Actions\Catalog\UpdatePriceListItem;
use App\Domain\Money;
use App\Http\Controllers\Controller;
use App\Http\Pagination\CursorPage;
use App\Http\Requests\Catalog\AddItemRequest;
use App\Http\Requests\Catalog\ItemPriceRequest;
use App\Http\Requests\Catalog\PageRequest;
use App\Http\Requests\Catalog\PriceListRequest;
use App\Http\Resources\PriceListItemResource;
use App\Http\Resources\PriceListResource;
use App\Models\PriceList;
use App\Models\PriceListItem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class PriceListController extends Controller
{
    /**
     * Price lists.
     *
     * @response array{data: list<PriceListResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     *
     * @throws AuthorizationException
     */
    public function index(PageRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', PriceList::class);

        return CursorPage::respond($request, PriceList::query(), PriceListResource::class);
    }

    /**
     * Add a price list.
     *
     * @throws AuthorizationException
     */
    public function store(PriceListRequest $request, CreatePriceList $create): JsonResponse
    {
        return (new PriceListResource($create->handle($request->string('name')->toString(), $this->actor($request))))->response()->setStatusCode(201);
    }

    /**
     * Rename or deactivate a price list.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function update(PriceListRequest $request, int $priceList, UpdatePriceList $update): PriceListResource
    {
        return new PriceListResource($update->handle($priceList, $request->string('name')->toString(), $request->boolean('is_active'), $this->actor($request)));
    }

    /**
     * A price list's items.
     *
     * @response array{data: list<PriceListItemResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function items(PageRequest $request, int $priceList): JsonResponse
    {
        Gate::authorize('viewAny', PriceList::class);

        // With the product: one query for the page, not one per item.
        $items = PriceListItem::query()->with('product')->where('price_list_id', PriceList::query()->findOrFail($priceList)->id);

        return CursorPage::respond($request, $items, PriceListItemResource::class);
    }

    /**
     * Add a price from a quantity.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function addItem(AddItemRequest $request, int $priceList, AddPriceListItem $add): JsonResponse
    {
        $item = $add->handle($priceList, $request->integer('product_id'), $request->integer('min_qty'), Money::centavos($request->integer('unit_price')), $this->actor($request));

        return (new PriceListItemResource($item))->response()->setStatusCode(201);
    }

    /**
     * Change a price.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function updateItem(ItemPriceRequest $request, int $priceList, int $item, UpdatePriceListItem $update): PriceListItemResource
    {
        return new PriceListItemResource($update->handle($priceList, $item, Money::centavos($request->integer('unit_price')), $this->actor($request)));
    }

    /**
     * Remove a price.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function removeItem(Request $request, int $priceList, int $item, RemovePriceListItem $remove): Response
    {
        $remove->handle($priceList, $item, $this->actor($request));

        return response()->noContent();
    }
}
