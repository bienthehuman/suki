<?php

declare(strict_types=1);

use App\Http\Pagination\CursorPage;
use App\Http\Problems\ProblemType;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::prefix('api/v1/_test')->middleware('api')->get('users', fn (Request $r) => CursorPage::respond($r, User::query(), JsonResource::class));
});

it('pages through a list with next cursors in a stable order', function () {
    $ids = User::factory()->count(5)->create()->pluck('id')->all();
    $seen = [];
    $cursor = null;

    do {
        $page = $this->getJson('/api/v1/_test/users?limit=2'.($cursor ? '&cursor='.urlencode($cursor) : ''))
            ->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['next_cursor', 'prev_cursor', 'limit']])
            ->assertJsonPath('meta.limit', 2);

        $seen = [...$seen, ...array_column($page->json('data'), 'id')];
        $cursor = $page->json('meta.next_cursor');
    } while ($cursor !== null);

    expect($seen)->toBe($ids);
});

it('defaults to 25 items', function () {
    User::factory()->count(30)->create();

    $this->getJson('/api/v1/_test/users')->assertJsonCount(25, 'data')->assertJsonPath('meta.limit', 25);
});

it('rejects a limit above 100 or below 1', function (int $limit) {
    $this->getJson("/api/v1/_test/users?limit={$limit}")
        ->assertStatus(422)
        ->assertJsonPath('type', ProblemType::Validation->uri())
        ->assertJsonStructure(['errors' => ['limit']]);
})->with([0, 101]);

it('rejects a cursor it did not issue', function () {
    $this->getJson('/api/v1/_test/users?cursor=not-a-cursor')
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['cursor']]);
});
