<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\ProductAccess;
use App\Actions\Catalog\UpdateProduct;
use App\Http\Controllers\Controller;
use App\Http\Pagination\CursorPage;
use App\Http\Requests\Catalog\ListProductsRequest;
use App\Http\Requests\Catalog\ProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Support\Search\Search;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ProductController extends Controller
{
    /**
     * Products, with the prices the caller may see.
     *
     * A customer user sees their own prices and tiers. A rep can pass `customer_id` for that customer's. Warehouse staff see none.
     *
     * `available` counts what can be ordered now in one warehouse: a customer user's order warehouse, a warehouse user's own, or for other staff `warehouse_id`, else the `customer_id`'s home warehouse.
     *
     * @response array{data: list<ProductResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     *
     * @throws AuthorizationException
     */
    public function index(ListProductsRequest $request, ProductAccess $access): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $actor = $this->actor($request);
        $customer = $access->priceFor($actor, $request->has('customer_id') ? $request->integer('customer_id') : null);
        $warehouse = $access->availableIn($actor, $request->has('warehouse_id') ? $request->integer('warehouse_id') : null, $customer);
        $products = $access->visible($actor);

        if ($request->filled('search')) {
            Search::apply($products, $request->string('search')->toString(), ['name', 'sku', 'barcode']);
        }

        return CursorPage::respond($request, $products, ProductResource::class, function ($page) use ($access, $actor, $customer, $warehouse): void {
            $access->showPrices($actor, $page, $customer);
            $access->showAvailable($page, $warehouse);
        });
    }

    /**
     * One product by its barcode.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function byBarcode(Request $request, string $code, ProductAccess $access): ProductResource
    {
        Gate::authorize('viewAny', Product::class);
        $actor = $this->actor($request);
        $product = $access->visible($actor)->where('barcode', mb_strtoupper(trim($code)))->firstOrFail();
        $customer = $access->priceFor($actor, null);
        $access->showPrices($actor, collect([$product]), $customer);
        $access->showAvailable(collect([$product]), $access->availableIn($actor, null, $customer));

        return new ProductResource($product);
    }

    /**
     * Add a product.
     *
     * @throws AuthorizationException
     */
    public function store(ProductRequest $request, CreateProduct $create, ProductAccess $access): JsonResponse
    {
        $product = $create->handle($request->product(), $this->actor($request));
        $access->showPrices($this->actor($request), collect([$product]), null);

        return (new ProductResource($product))->response()->setStatusCode(201);
    }

    /**
     * Change or deactivate a product.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function update(ProductRequest $request, int $product, UpdateProduct $update, ProductAccess $access): ProductResource
    {
        $saved = $update->handle($product, [...$request->product(), 'is_active' => $request->boolean('is_active')], $this->actor($request));
        $access->showPrices($this->actor($request), collect([$saved]), null);

        return new ProductResource($saved);
    }
}
