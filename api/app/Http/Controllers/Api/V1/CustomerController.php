<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Credit\CreditExposure;
use App\Actions\Customers\CreateCustomer;
use App\Actions\Customers\CustomerAccess;
use App\Actions\Customers\HoldCustomer;
use App\Actions\Customers\ReleaseHold;
use App\Actions\Customers\UpdateCustomer;
use App\Domain\Orders\InvalidTransition;
use App\Http\Controllers\Controller;
use App\Http\Pagination\CursorPage;
use App\Http\Requests\Customers\CustomerRequest;
use App\Http\Requests\Customers\ListCustomersRequest;
use App\Http\Requests\Orders\ReasonRequest;
use App\Http\Resources\CreditResource;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Support\Search\Search;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class CustomerController extends Controller
{
    /**
     * Customers, with their credit.
     *
     * @response array{data: list<CustomerResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     *
     * @throws AuthorizationException
     */
    public function index(ListCustomersRequest $request, CustomerAccess $access, CreditExposure $credit): JsonResponse
    {
        Gate::authorize('viewAny', Customer::class);
        $customers = $access->visible($this->actor($request));

        if ($request->filled('search')) {
            Search::apply($customers, $request->string('search')->toString(), ['name', 'code']);
        }

        if ($request->has('on_hold')) {
            $customers->where('is_on_hold', $request->boolean('on_hold'));
        }

        return CursorPage::respond($request, $customers, CustomerResource::class, function ($page) use ($credit): void {
            $exposure = $credit->many(array_values($page->map(fn (Customer $c): int => $c->id)->all()));
            $page->each(function (Customer $c) use ($exposure): void {
                $c->exposure = $exposure[$c->id];
            });
        });
    }

    /**
     * One customer, with their credit.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function show(Request $request, int $customer, CustomerAccess $access, CreditExposure $credit): CustomerResource
    {
        return $this->withCredit($access->find($this->actor($request), $customer, 'view'), $credit);
    }

    /**
     * Add a customer. Admin only.
     *
     * `credit_limit` is in centavos. The rep must be an active sales rep. Without a price list they pay base prices; without a home warehouse their orders go to the first active one.
     *
     * @throws AuthorizationException
     */
    public function store(CustomerRequest $request, CreateCustomer $create, CreditExposure $credit): JsonResponse
    {
        return $this->withCredit($create->handle($request->customer(), $this->actor($request)), $credit)->response()->setStatusCode(201);
    }

    /**
     * Change a customer. Admin only.
     *
     * Holds have their own endpoints. A new credit limit applies to the next submit; orders already submitted keep their prices and warehouse. Deactivating signs the customer's buyers out.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function update(CustomerRequest $request, int $customer, UpdateCustomer $update, CreditExposure $credit): CustomerResource
    {
        return $this->withCredit($update->handle($customer, [...$request->customer(), 'is_active' => $request->boolean('is_active')], $this->actor($request)), $credit);
    }

    /**
     * Put a customer on hold.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function hold(ReasonRequest $request, int $customer, HoldCustomer $hold, CreditExposure $credit): CustomerResource
    {
        return $this->withCredit($hold->handle($customer, $request->string('reason')->toString(), $this->actor($request)), $credit);
    }

    /**
     * Release a customer's hold.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function releaseHold(ReasonRequest $request, int $customer, ReleaseHold $release, CreditExposure $credit): CustomerResource
    {
        return $this->withCredit($release->handle($customer, $request->string('reason')->toString(), $this->actor($request)), $credit);
    }

    /**
     * A customer user's own credit.
     *
     * @throws AuthorizationException
     */
    public function credit(Request $request, CreditExposure $credit): CreditResource
    {
        $customer = $this->actor($request)->customer ?? throw new AuthorizationException;
        $customer->exposure = $credit->handle($customer->id);

        return new CreditResource($customer);
    }

    private function withCredit(Customer $customer, CreditExposure $credit): CustomerResource
    {
        $customer->exposure = $credit->handle($customer->id);

        return new CustomerResource($customer);
    }
}
