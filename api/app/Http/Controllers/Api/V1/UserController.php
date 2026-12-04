<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Users\CreateUser;
use App\Actions\Users\UpdateUser;
use App\Http\Controllers\Controller;
use App\Http\Pagination\CursorPage;
use App\Http\Requests\Users\ListUsersRequest;
use App\Http\Requests\Users\UserRequest;
use App\Http\Resources\AccountResource;
use App\Models\User;
use App\Support\Search\Search;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class UserController extends Controller
{
    /**
     * Accounts, staff and buyers. Admin only.
     *
     * @response array{data: list<AccountResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     *
     * @throws AuthorizationException
     */
    public function index(ListUsersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);
        $users = User::query()->with('customer');

        if ($request->filled('search')) {
            Search::apply($users, $request->string('search')->toString(), ['name', 'email']);
        }
        if ($request->filled('role')) {
            $users->where('role', $request->string('role')->toString());
        }
        if ($request->has('is_active')) {
            $users->where('is_active', $request->boolean('is_active'));
        }

        return CursorPage::respond($request, $users, AccountResource::class);
    }

    /**
     * Add an account, with a password of at least 12 characters for the admin to pass on.
     *
     * A buyer (`role: customer`) needs `customer_id`, and warehouse staff `warehouse_id`.
     *
     * @throws AuthorizationException
     */
    public function store(UserRequest $request, CreateUser $create): JsonResponse
    {
        $data = [...$request->account(), 'customer_id' => $request->filled('customer_id') ? $request->integer('customer_id') : null, 'password' => $request->string('password')->toString()];

        return (new AccountResource($create->handle($data, $this->actor($request))->load('customer')))->response()->setStatusCode(201);
    }

    /**
     * Change an account: name, email, role, warehouse, active, or a new password.
     *
     * Deactivating, or a new password, signs the account out everywhere. A buyer stays a buyer of the same company, and staff can't become buyers. One admin always stays active, and an admin can't deactivate or re-role themselves.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function update(UserRequest $request, int $user, UpdateUser $update): AccountResource
    {
        $data = [...$request->account(), 'is_active' => $request->boolean('is_active'), 'password' => $request->filled('password') ? $request->string('password')->toString() : null];

        return new AccountResource($update->handle($user, $data, $this->actor($request))->load('customer'));
    }
}
