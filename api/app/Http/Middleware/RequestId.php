<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * A request ID on every response (docs/API.md, Request IDs). It is made here,
 * never taken from the client, put in the log context so every line written
 * for the request carries it, and sent back as X-Request-Id. A server error's
 * problem body also names it in `instance` (ProblemRenderer), so a client can
 * show it and a crash report can be matched to the log line (D35).
 */
final class RequestId
{
    public const string HEADER = 'X-Request-Id';

    public const string CONTEXT = 'request_id';

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) Str::uuid7();
        Context::add(self::CONTEXT, $id);

        $response = $next($request);
        // Set, not added: a replayed idempotent response carries this request's ID, not the first one's.
        $response->headers->set(self::HEADER, $id);

        return $response;
    }

    /** This request's ID, or null outside a request (a console command, a queued job). */
    public static function current(): ?string
    {
        $id = Context::get(self::CONTEXT);

        return is_string($id) ? $id : null;
    }
}
