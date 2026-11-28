<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

it('reports healthy on /up', function () {
    $this->get('/up')->assertOk();
});

it('runs against the configured database, not SQLite', function () {
    expect(DB::connection()->getDriverName())->not->toBe('sqlite')
        ->and(DB::select('select 1 as ok')[0]->ok)->toEqual(1);
});
