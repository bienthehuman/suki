<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Idempotency\KeyInUse;
use App\Http\Idempotency\KeyReused;
use App\Models\User;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Warehouse POSTs (docs/API.md, "Idempotency"): a retried request with the same
 * Idempotency-Key gets the first one's response instead of running again.
 *
 * The key's row is claimed before the action runs and holds its response after. A retry
 * that arrives while the first is still running waits for it. Nothing wraps the action in
 * a transaction: actions keep their own, with their deadlock retries.
 */
final class Idempotent
{
    public const string HEADER = 'Idempotency-Key';

    public const string REPLAYED = 'Idempotent-Replayed';

    /** How long a retry waits for the first request, below PHP's 30-second limit (config app.idempotency_wait_seconds). */
    public const int WAIT_SECONDS = 20;

    /** A claim this old with no response belongs to a request that died: take it over. */
    public const int ABANDONED_SECONDS = 120;

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header(self::HEADER);
        if (! is_string($key) || ! Str::isUuid($key)) {
            throw ValidationException::withMessages([self::HEADER => [$key === null
                ? 'Send an Idempotency-Key header: a UUID, new for each action and the same for its retries.'
                : 'The Idempotency-Key header must be a UUID.']]);
        }

        $user = $request->user();
        assert($user instanceof User); // behind auth:sanctum
        $id = ['user_id' => $user->id, 'idempotency_key' => strtolower($key)];
        $fingerprint = [
            'method' => $request->method(),
            'path' => '/'.$request->path(),
            'request_hash' => hash('sha256', (string) json_encode(self::canonical($request->all()), JSON_THROW_ON_ERROR)),
        ];

        $replay = $this->claim($id, $fingerprint);
        if ($replay !== null) {
            return $replay;
        }

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            $this->release($id);
            throw $e;
        }

        // A server error or a rate limit says nothing about the action: let the retry run it.
        if ($response->getStatusCode() >= 500 || $response->getStatusCode() === 429) {
            $this->release($id);

            return $response;
        }

        $body = $response->getContent();
        $this->rows($id)->update(['response_status' => $response->getStatusCode(), 'response_body' => $body === false || $body === '' ? null : $body]);

        return $response;
    }

    /**
     * Claims the key for this request, or returns the response to replay.
     *
     * @param  array{user_id: int, idempotency_key: string}  $id
     * @param  array{method: string, path: string, request_hash: string}  $fingerprint
     */
    private function claim(array $id, array $fingerprint): ?Response
    {
        $deadline = microtime(true) + config()->integer('app.idempotency_wait_seconds', self::WAIT_SECONDS);

        while (true) {
            try {
                // A savepoint inside a caller's transaction: PostgreSQL aborts a transaction on a failed insert.
                DB::transaction(fn () => DB::table('idempotency_keys')->insert([...$id, ...$fingerprint, 'created_at' => now()]));

                return null;
            } catch (UniqueConstraintViolationException) {
                // Claimed before: replay it, or wait for it.
            }

            $row = $this->rows($id)->first();
            if ($row === null) {
                continue; // the first request failed and let go of the key in between
            }
            if ($row->method !== $fingerprint['method'] || $row->path !== $fingerprint['path'] || $row->request_hash !== $fingerprint['request_hash']) {
                throw new KeyReused('This Idempotency-Key was used for a different request. Use a new key for each action.');
            }
            if ($row->response_status !== null) {
                return self::replay((int) $row->response_status, is_string($row->response_body) ? $row->response_body : null);
            }

            $claimedAt = Carbon::parse((string) $row->created_at);
            if ($claimedAt->lt(now()->subSeconds(self::ABANDONED_SECONDS))
                && $this->rows($id)->whereNull('response_status')->where('created_at', $row->created_at)->update(['created_at' => now()]) === 1) {
                return null; // took over a claim whose request died
            }
            if (microtime(true) >= $deadline) {
                throw new KeyInUse('A request with this Idempotency-Key is still running. Retry later with the same key.');
            }
            usleep(100_000);
        }
    }

    /** @param  array{user_id: int, idempotency_key: string}  $id */
    private function release(array $id): void
    {
        $this->rows($id)->whereNull('response_status')->delete();
    }

    /** @param  array{user_id: int, idempotency_key: string}  $id */
    private function rows(array $id): Builder
    {
        return DB::table('idempotency_keys')->where('user_id', $id['user_id'])->where('idempotency_key', $id['idempotency_key']);
    }

    private static function replay(int $status, ?string $body): Response
    {
        return response($body ?? '', $status, [
            'Content-Type' => $status >= 400 ? 'application/problem+json' : 'application/json',
            self::REPLAYED => 'true',
        ]);
    }

    /** The body with object keys sorted at every level, so key order doesn't change the hash. */
    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::canonical(...), $value);
    }
}
