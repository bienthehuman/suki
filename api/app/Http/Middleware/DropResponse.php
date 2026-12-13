<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Testing\TruncatedResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Test-only (docs/API.md, "Dropped-response switch"): with `X-Test-Drop-Response: 1`, the
 * request runs and commits as usual, but the client gets a broken response, as if the
 * network dropped on the way back. It shows a client's retry with the same Idempotency-Key
 * getting the replayed answer instead of running again.
 *
 * Only in the `local` and `demo` environments. Everywhere else the header does nothing.
 * Runs outside the route middleware, so Idempotent has stored the response before it breaks.
 */
final class DropResponse
{
    public const string HEADER = 'X-Test-Drop-Response';

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if ($request->header(self::HEADER) !== '1' || ! app()->environment('local', 'demo')) {
            return $response;
        }

        return TruncatedResponse::from($response);
    }
}
