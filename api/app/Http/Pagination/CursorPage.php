<?php

declare(strict_types=1);

namespace App\Http\Pagination;

use Closure;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilderContract;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The one list contract (docs/API.md, Pagination):
 *   GET ...?cursor=&limit=  →  { data: [...], meta: { next_cursor, prev_cursor, limit } }
 * Lists always sort by a stable key; `id` is added when the query has no order.
 */
final class CursorPage
{
    public const int DEFAULT_LIMIT = 25;

    public const int MAX_LIMIT = 100;

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  EloquentBuilder<TModel>|QueryBuilder  $query
     * @param  class-string<JsonResource>  $resource
     * @param  (Closure(Collection<int, TModel>): void)|null  $prepare  fills in what the page's items need, all at once
     */
    public static function respond(Request $request, QueryBuilderContract $query, string $resource, ?Closure $prepare = null): JsonResponse
    {
        $input = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
            'cursor' => ['sometimes', 'string', 'max:1000'],
        ]);

        $limit = (int) ($input['limit'] ?? self::DEFAULT_LIMIT);
        $cursor = null;

        if (isset($input['cursor'])) {
            $cursor = Cursor::fromEncoded($input['cursor']);

            if ($cursor === null) {
                throw ValidationException::withMessages(['cursor' => 'The cursor is invalid or has expired.']);
            }
        }

        $base = $query instanceof EloquentBuilder ? $query->getQuery() : $query;
        if ($base->orders === null || $base->orders === []) {
            $query->orderBy($query instanceof EloquentBuilder ? $query->getModel()->getQualifiedKeyName() : 'id');
        }

        $page = $query->cursorPaginate($limit, ['*'], 'cursor', $cursor);

        if ($prepare !== null) {
            /** @var Collection<int, TModel> $items */
            $items = collect($page->items());
            $prepare($items);
        }

        return new JsonResponse([
            'data' => $resource::collection($page->items())->resolve($request),
            'meta' => [
                'next_cursor' => $page->nextCursor()?->encode(),
                'prev_cursor' => $page->previousCursor()?->encode(),
                'limit' => $limit,
            ],
        ]);
    }
}
