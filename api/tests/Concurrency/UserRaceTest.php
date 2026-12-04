<?php

declare(strict_types=1);

use App\Auth\Role;
use App\Models\User;
use Tests\Concurrency\Parallel;

it('leaves one admin active when two admins deactivate each other at once', function () {
    [$a, $b] = [User::factory()->create(['role' => Role::Admin]), User::factory()->create(['role' => Role::Admin])];
    $jobs = [];
    for ($i = 0; $i < 5; $i++) {
        array_push($jobs, ['deactivate', [$b->id, $a->id]], ['deactivate', [$a->id, $b->id]]);
    }
    $outcomes = Parallel::run($jobs);

    expect(User::query()->where('role', Role::Admin)->where('is_active', true)->count())->toBe(1)
        ->and(array_filter($outcomes, fn (string $o): bool => str_starts_with($o, 'ValidationException')))->not->toBeEmpty();
});
