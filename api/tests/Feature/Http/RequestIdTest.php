<?php

declare(strict_types=1);

use App\Http\Middleware\RequestId;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;

// Slice 3.3 (S2): a request ID on every response, in a server error's problem
// body, and on every log line written for the request (docs/API.md, Request IDs).

const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

beforeEach(function () {
    Route::prefix('api/v1/_test')->middleware('api')->group(function () {
        Route::get('boom', fn () => throw new RuntimeException('secret internals'));
        Route::get('logs', function () {
            Log::info('picked a line');

            return ['ok' => true];
        });
    });

    config(['logging.channels.test' => ['driver' => 'monolog', 'handler' => TestHandler::class], 'logging.default' => 'test']);
    $this->logged = function (): array {
        $handler = Log::channel('test')->getLogger()->getHandlers()[0];
        assert($handler instanceof TestHandler);

        return $handler->getRecords();
    };
});

it('sends a new request ID with every response, errors included', function (string $method, string $uri, int $status) {
    $first = $this->json($method, $uri)->assertStatus($status);
    $second = $this->json($method, $uri)->assertStatus($status);

    expect($first->headers->get(RequestId::HEADER))->toMatch(UUID)
        ->and($second->headers->get(RequestId::HEADER))->toMatch(UUID)
        ->not->toBe($first->headers->get(RequestId::HEADER));
})->with([
    'a success' => ['GET', '/up', 200],
    'a 404' => ['GET', '/api/v1/no-such-thing', 404],
    'a 401' => ['GET', '/api/v1/me', 401],
    'a 422' => ['POST', '/api/v1/auth/login', 422],
    'a 500' => ['GET', '/api/v1/_test/boom', 500],
]);

it('names the request in a server error, so the client can show it', function () {
    config(['app.debug' => false]);

    $response = $this->getJson('/api/v1/_test/boom')->assertStatus(500);

    expect($response->json('instance'))->toBe('urn:uuid:'.$response->headers->get(RequestId::HEADER));
});

it('leaves instance out of a client error', function () {
    $this->getJson('/api/v1/no-such-thing')->assertNotFound()->assertJsonMissingPath('instance');
});

it('makes its own ID, ignoring one the client sends', function () {
    $response = $this->getJson('/up', [RequestId::HEADER => 'not-from-you']);

    expect($response->headers->get(RequestId::HEADER))->toMatch(UUID);
});

it('puts the ID on every log line for the request, the error report included', function () {
    $ok = $this->getJson('/api/v1/_test/logs')->assertOk();
    $boom = $this->getJson('/api/v1/_test/boom')->assertStatus(500);

    $ids = collect(($this->logged)())->mapWithKeys(fn (LogRecord $r): array => [$r->message => $r->extra[RequestId::CONTEXT] ?? $r->context[RequestId::CONTEXT] ?? null]);

    expect($ids['picked a line'])->toBe($ok->headers->get(RequestId::HEADER))
        ->and($ids['secret internals'])->toBe($boom->headers->get(RequestId::HEADER));
});
