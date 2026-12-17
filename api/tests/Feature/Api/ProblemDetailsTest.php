<?php

declare(strict_types=1);

use App\Http\Problems\ProblemException;
use App\Http\Problems\ProblemType;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response as AccessResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

final class FakeInsufficientStock extends ProblemException
{
    public static function problemType(): ProblemType
    {
        return ProblemType::InsufficientStock;
    }
}

beforeEach(function () {
    Route::prefix('api/v1/_test')->middleware('api')->group(function () {
        Route::post('validate', fn (Request $r) => $r->validate(['sku' => ['required', 'string'], 'qty' => ['required', 'integer', 'min:1']]));
        Route::get('unauthenticated', fn () => throw new AuthenticationException);
        Route::get('forbidden', fn () => throw new AuthorizationException);
        Route::get('hidden', fn () => AccessResponse::denyAsNotFound()->authorize());
        Route::get('missing-model', fn () => User::query()->findOrFail(999_999));
        Route::get('conflict', fn () => throw new FakeInsufficientStock('2 lines can\'t be reserved.', ['lines' => [['product_id' => 12, 'requested' => 10, 'available' => 4]]]));
        Route::get('boom', fn () => throw new RuntimeException('secret internals'));
        Route::get('throttled', fn () => 'ok')->middleware('throttle:1,1');
    });
});

function assertProblem(TestResponse $response, ProblemType $type, int $status): TestResponse
{
    return $response
        ->assertStatus($status)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertExactJsonStructure(['type', 'title', 'status', 'detail', 'errors', ...($status >= 500 ? ['instance'] : [])])
        ->assertJson(['type' => $type->uri(), 'title' => $type->title(), 'status' => $status]);
}

it('returns validation errors as a 422 problem with field messages', function () {
    assertProblem($this->postJson('/api/v1/_test/validate', ['qty' => 0]), ProblemType::Validation, 422)
        ->assertJsonStructure(['errors' => ['sku', 'qty']]);
});

it('returns 401 when not logged in', function () {
    assertProblem($this->getJson('/api/v1/_test/unauthenticated'), ProblemType::Unauthenticated, 401);
});

it('returns 403 for a permission failure', function () {
    assertProblem($this->getJson('/api/v1/_test/forbidden'), ProblemType::Forbidden, 403);
});

it('returns 404, not 403, for a record outside your scope', function () {
    assertProblem($this->getJson('/api/v1/_test/hidden'), ProblemType::NotFound, 404);
});

it('returns 404 without naming the model for a missing record', function () {
    assertProblem($this->getJson('/api/v1/_test/missing-model'), ProblemType::NotFound, 404)
        ->assertJsonMissingPath('debug')
        ->assertDontSee('User');
});

it('returns 404 for an unknown route, even without an Accept header', function () {
    assertProblem($this->get('/api/v1/no-such-thing'), ProblemType::NotFound, 404);
});

it('returns 405 for a wrong method', function () {
    assertProblem($this->deleteJson('/api/v1'), ProblemType::MethodNotAllowed, 405);
});

it('returns a business-rule failure as 409 with its details', function () {
    assertProblem($this->getJson('/api/v1/_test/conflict'), ProblemType::InsufficientStock, 409)
        ->assertJsonPath('detail', '2 lines can\'t be reserved.')
        ->assertJsonPath('errors.lines.0.available', 4);
});

it('hides internals of a server error unless debugging', function () {
    config(['app.debug' => false]);

    assertProblem($this->getJson('/api/v1/_test/boom'), ProblemType::ServerError, 500)
        ->assertJsonPath('detail', 'Something went wrong on our side.')
        ->assertDontSee('secret internals');
});

it('returns 429 with Retry-After when rate limited', function () {
    $this->getJson('/api/v1/_test/throttled')->assertOk();

    assertProblem($this->getJson('/api/v1/_test/throttled'), ProblemType::TooManyRequests, 429)
        ->assertHeader('Retry-After');
});

it('serves each problem type URI as a description', function () {
    $this->getJson('/problems/insufficient-stock')
        ->assertOk()
        ->assertJson(['title' => 'Insufficient stock', 'status' => 409]);

    assertProblem($this->getJson('/problems/no-such-type'), ProblemType::NotFound, 404);
});
